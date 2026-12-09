<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Activity\ActivityService;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Activity\Messages\FinanceChanged;
use Plugin\Association\Entity\AllocationSource;
use Plugin\Association\Entity\BankEntry;
use Plugin\Association\Entity\BankStatement;
use Plugin\Association\Entity\Charge;
use Plugin\Association\Entity\ChargeKind;
use Plugin\Association\Entity\Debit;
use Plugin\Association\Entity\EntryAssignment;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Import\RejectedException;
use Plugin\Association\Repository\AllocationRepository;
use Plugin\Association\Repository\BankEntryRepository;
use Plugin\Association\Repository\BankStatementRepository;
use Plugin\Association\Repository\DebitRepository;
use Plugin\Association\Repository\MemberRepository;
use Plugin\Association\Security\FinanceCipher;
use Plugin\Association\Sepa\Candidates;
use Plugin\Association\Sepa\Decision;
use Plugin\Association\Sepa\Iban;
use Plugin\Association\Sepa\Matcher;
use Plugin\Association\Sepa\StatementLine;
use Plugin\Association\Sepa\StatementReader;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

readonly class BankService
{
    public const int MAX_BYTES = 10_485_760;
    public const string DEFAULT_RETURN_REASON = 'MS03';

    public function __construct(
        private BankStatementRepository $statements,
        private BankEntryRepository $entries,
        private AllocationRepository $allocations,
        private DebitRepository $debits,
        private MemberRepository $members,
        private StatementReader $reader,
        private Matcher $matcher,
        private ChargeService $ledger,
        private CollectionService $collections,
        private MandateService $mandates,
        private FinanceCipher $cipher,
        private Iban $iban,
        private ActivityService $activity,
        private EntityManagerInterface $entityManager,
        private TranslatorInterface $translator,
        private ClockInterface $clock,
    ) {}

    /**
     * @return list<BankStatement>
     */
    public function statements(Organization $organization): array
    {
        return $this->statements->findForOrganization($organization);
    }

    /**
     * @return list<BankEntry>
     */
    public function unassigned(Organization $organization): array
    {
        return $this->entries->findUnassigned($organization);
    }

    public function countUnassigned(Organization $organization): int
    {
        return $this->entries->countUnassigned($organization);
    }

    /**
     * @return list<BankEntry>
     */
    public function entries(Organization $organization): array
    {
        return $this->entries->findForOrganization($organization);
    }

    public function find(Organization $organization, int $id): ?BankEntry
    {
        return $this->entries->findOneOfOrganization($organization, $id);
    }

    public function maskedIban(BankEntry $entry): string
    {
        $iban = $this->cipher->counterpartyIbanOf($entry);

        return $iban === null ? '-' : $this->iban->mask($iban);
    }

    public function import(Organization $organization, string $contents, ?User $actor): BankStatement
    {
        if (strlen($contents) > self::MAX_BYTES) {
            throw new RejectedException('association_admin_bank.error_too_large', ['%max%' => intdiv(self::MAX_BYTES, 1_048_576)]);
        }
        $parsed = $this->reader->read($contents);
        $own = $organization->getIban();
        if ($own === null || !$this->iban->same($own, $parsed->account)) {
            throw new RejectedException('association_admin_bank.error_other_account', ['%account%' => $this->iban->mask($parsed->account)]);
        }
        $checksum = hash('sha256', $contents);
        if ($this->statements->findOneByChecksum($organization, $checksum) !== null) {
            throw new RejectedException('association_admin_bank.error_already_imported');
        }

        $statement = new BankStatement(
            $organization,
            $this->iban->normalise($parsed->account),
            $parsed->format,
            $parsed->fromOn,
            $parsed->toOn,
            $checksum,
            (string) $actor?->getName(),
            $this->clock->now(),
        );
        $this->entityManager->persist($statement);

        $fingerprints = [];
        foreach ($parsed->lines as $line) {
            $fingerprints[] = $line->fingerprint();
        }
        $known = array_flip($this->entries->findKnownFingerprints($organization, $fingerprints));
        $new = [];
        $duplicates = 0;
        $refused = 0;
        foreach ($parsed->lines as $line) {
            $fingerprint = $line->fingerprint();
            if ($line->currency !== $organization->getCurrency()) {
                ++$refused;
                continue;
            }
            if (isset($known[$fingerprint])) {
                ++$duplicates;
                continue;
            }
            $known[$fingerprint] = true;
            $new[] = [$line, $this->store($organization, $statement, $line)];
        }
        $statement->recordCounts(count($parsed->lines), count($new), $duplicates, $refused);
        $this->entityManager->flush();

        $candidates = $this->candidates($organization);
        foreach ($new as [$line, $entry]) {
            $decision = $this->matcher->decide($line, $candidates);
            $this->apply($entry, $decision, $line, $actor);
            if ($decision->kind !== Decision::NONE && $decision->kind !== Decision::SUGGESTION) {
                $candidates = $this->candidates($organization);
            }
        }
        $this->entityManager->flush();
        $this->activity->log(FinanceChanged::TYPE, $actor, [
            'change' => FinanceChanged::STATEMENT_IMPORTED,
            'id' => (int) $statement->getId(),
            'count' => count($new),
        ]);

        return $statement;
    }

    /**
     * @return list<Charge>
     */
    public function suggestedCharges(BankEntry $entry): array
    {
        return $this->ledger->findMany($entry->getOrganization(), $entry->getSuggestedCharges());
    }

    public function confirmSuggestion(BankEntry $entry, ?User $actor): bool
    {
        $charges = $this->suggestedCharges($entry);
        if ($entry->getAssignment() !== null || $charges === []) {
            return false;
        }
        $credited = $this->ledger->credited($entry->getOrganization());
        $amounts = [];
        $remaining = $entry->getAmount();
        foreach ($charges as $charge) {
            $share = min($remaining, $this->ledger->openOf($charge, $credited));
            if ($share > 0) {
                $amounts[(int) $charge->getId()] = $share;
                $remaining -= $share;
            }
        }

        return $this->allocate($entry, $amounts, $actor) === [];
    }

    /**
     * @param array<int, int> $amounts charge id => amount
     * @return list<TranslatableMessage>
     */
    public function allocate(BankEntry $entry, array $amounts, ?User $actor): array
    {
        $violations = $this->allocationViolations($entry, $amounts);
        if ($violations !== []) {
            return $violations;
        }
        foreach ($this->ledger->findMany($entry->getOrganization(), array_keys($amounts)) as $charge) {
            $this->ledger->allocate($charge, $amounts[(int) $charge->getId()], $entry->getBookedOn(), AllocationSource::Bank, $entry);
        }
        $entry->assign(EntryAssignment::Allocated);
        $this->entityManager->flush();
        $this->log(FinanceChanged::ENTRY_ASSIGNED, $entry, $actor);

        return [];
    }

    /**
     * @param array<int, int> $amounts
     * @return list<TranslatableMessage>
     */
    public function allocationViolations(BankEntry $entry, array $amounts): array
    {
        if ($entry->getAssignment() !== null || !$entry->isCredit()) {
            return [new TranslatableMessage('association_admin_bank.violation_assigned')];
        }
        $amounts = array_filter($amounts, static fn(int $amount): bool => $amount !== 0);
        if ($amounts === []) {
            return [new TranslatableMessage('association_admin_bank.violation_no_amount')];
        }
        $charges = $this->ledger->findMany($entry->getOrganization(), array_keys($amounts));
        $credited = $this->ledger->credited($entry->getOrganization());
        $violations = [];
        foreach ($charges as $charge) {
            $amount = $amounts[(int) $charge->getId()];
            if ($amount < 0 || $amount > $this->ledger->openOf($charge, $credited)) {
                $violations[] = new TranslatableMessage('association_admin_bank.violation_over_open', ['%reference%' => $charge->getReference()]);
            }
        }
        if (count($charges) !== count($amounts)) {
            $violations[] = new TranslatableMessage('association_admin_bank.violation_no_amount');
        }
        if (array_sum($amounts) > $entry->getAmount()) {
            $violations[] = new TranslatableMessage('association_admin_bank.violation_over_entry');
        }

        return $violations;
    }

    public function markOtherIncome(BankEntry $entry, ?User $actor): bool
    {
        if ($entry->getAssignment() !== null || !$entry->isCredit()) {
            return false;
        }
        $entry->assign(EntryAssignment::OtherIncome);
        $this->entityManager->flush();
        $this->log(FinanceChanged::ENTRY_ASSIGNED, $entry, $actor);

        return true;
    }

    public function mayRelease(BankEntry $entry): bool
    {
        if ($entry->getAssignment() === EntryAssignment::OtherIncome) {
            return true;
        }
        if ($entry->getAssignment() !== EntryAssignment::Allocated) {
            return false;
        }
        foreach ($this->allocations->findForEntry($entry) as $allocation) {
            if ($allocation->getSource() !== AllocationSource::Bank) {
                return false;
            }
        }

        return true;
    }

    public function release(BankEntry $entry, ?User $actor): bool
    {
        if (!$this->mayRelease($entry)) {
            return false;
        }
        foreach ($this->allocations->findForEntry($entry) as $allocation) {
            $allocation->getCharge()->removeAllocation($allocation);
            $this->entityManager->remove($allocation);
        }
        $entry->assign(null);
        $this->entityManager->flush();
        $this->log(FinanceChanged::ENTRY_RELEASED, $entry, $actor);

        return true;
    }

    public function recordReturn(Debit $debit, string $reason, ?User $actor): int
    {
        $code = strtoupper(trim($reason));
        if ($code === '') {
            $code = self::DEFAULT_RETURN_REASON;
        }

        return $this->collections->returnDebit($debit, $this->ledger->today(), $code, null, $actor);
    }

    public function returnFeeOffer(BankEntry $entry): ?int
    {
        if ($entry->getAssignment() !== EntryAssignment::Returned || $entry->getEndToEndId() === null) {
            return null;
        }
        $debit = $this->debits->findOneByEndToEndId($entry->getOrganization(), $entry->getEndToEndId());
        $fee = $debit === null ? 0 : abs($entry->getAmount()) - $debit->getAmount();

        return $fee > 0 ? $fee : null;
    }

    public function chargeReturnFee(Debit $debit, int $amount, ?User $actor): Charge
    {
        return $this->ledger->createManual(
            $debit->getPayer(),
            ChargeKind::ReturnFee,
            $amount,
            $this->translator->trans('association_admin_bank.description_return_fee', ['%reference%' => $debit->getEndToEndId()]),
            $this->ledger->today(),
            $actor,
        );
    }

    public function debitOf(BankEntry $entry): ?Debit
    {
        return $entry->getEndToEndId() === null ? null : $this->debits->findOneByEndToEndId($entry->getOrganization(), $entry->getEndToEndId());
    }

    private function store(Organization $organization, BankStatement $statement, StatementLine $line): BankEntry
    {
        $entry = new BankEntry($organization, $statement, $line->fingerprint(), $line->bookedOn, $line->amount, $line->currency, $this->clock->now());
        $entry->setBankReference($line->bankReference === null ? null : mb_substr($line->bankReference, 0, 64));
        $entry->setValueOn($line->valueOn);
        $entry->setCounterpartyName($line->counterpartyName === null ? null : mb_substr($line->counterpartyName, 0, 140));
        $this->cipher->setCounterpartyIban($entry, $line->counterpartyIban);
        $entry->setRemittance($line->remittance);
        $entry->setEndToEndId($line->endToEndId === null ? null : mb_substr($line->endToEndId, 0, 35));
        $entry->setMandateReference($line->mandateReference === null ? null : mb_substr($line->mandateReference, 0, 35));
        $entry->setReturnReason($line->returnReason === null ? null : mb_substr($line->returnReason, 0, 4));
        $entry->setReversal($line->reversal);
        $this->entityManager->persist($entry);

        return $entry;
    }

    private function apply(BankEntry $entry, Decision $decision, StatementLine $line, ?User $actor): void
    {
        if ($decision->kind === Decision::DEBIT && $decision->debit !== null) {
            $this->collections->settle($decision->debit, $entry->getBookedOn(), $entry);
            $entry->assign(EntryAssignment::Allocated);
        } elseif ($decision->kind === Decision::RETURN && $decision->debit !== null) {
            $this->collections->returnDebit($decision->debit, $entry->getBookedOn(), $line->returnReason ?? self::DEFAULT_RETURN_REASON, $entry, $actor);
            $entry->assign(EntryAssignment::Returned);
        } elseif ($decision->kind === Decision::REFERENCE) {
            foreach ($decision->allocations as $allocation) {
                $this->ledger->allocate($allocation['charge'], $allocation['amount'], $entry->getBookedOn(), AllocationSource::Bank, $entry);
            }
            $entry->assign(EntryAssignment::Allocated);
        } elseif ($decision->kind === Decision::SUGGESTION) {
            $ids = [];
            foreach ($decision->allocations as $allocation) {
                $ids[] = (int) $allocation['charge']->getId();
            }
            $entry->suggest($decision->payer, $ids);
        }
        $this->entityManager->flush();
    }

    private function candidates(Organization $organization): Candidates
    {
        $debits = [];
        foreach ($this->debits->findForOrganization($organization) as $debit) {
            if ($debit->getCollection()->isExported()) {
                $debits[$debit->getEndToEndId()] = $debit;
            }
        }
        $outstanding = [];
        foreach ($this->ledger->all($organization) as $row) {
            if ($row['state']->isOutstanding() && $row['open'] > 0) {
                $outstanding[] = ['charge' => $row['charge'], 'open' => $row['open']];
            }
        }
        $payers = [];
        foreach ($this->mandates->all($organization) as $mandate) {
            $iban = $this->mandates->ibanOf($mandate);
            if ($iban !== null) {
                $payers[$this->iban->normalise($iban)] = $mandate->getPayer();
            }
        }
        $members = [];
        foreach ($this->members->findForOrganization($organization) as $member) {
            if (!$member->isPseudonymised()) {
                $members[] = $member;
            }
        }

        return new Candidates($debits, $outstanding, $payers, $members);
    }

    private function log(string $change, BankEntry $entry, ?User $actor): void
    {
        $this->activity->log(FinanceChanged::TYPE, $actor, ['change' => $change, 'id' => (int) $entry->getId()]);
    }
}
