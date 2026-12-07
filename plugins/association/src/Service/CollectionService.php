<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Activity\ActivityService;
use App\Entity\User;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Activity\Messages\FinanceChanged;
use Plugin\Association\Entity\AllocationSource;
use Plugin\Association\Entity\BankEntry;
use Plugin\Association\Entity\Charge;
use Plugin\Association\Entity\Collection;
use Plugin\Association\Entity\CollectionState;
use Plugin\Association\Entity\Debit;
use Plugin\Association\Entity\NoticeKind;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\PaymentMethod;
use Plugin\Association\Entity\SequenceType;
use Plugin\Association\Repository\AllocationRepository;
use Plugin\Association\Repository\CollectionRepository;
use Plugin\Association\Repository\DebitRepository;
use Plugin\Association\Sepa\Batch;
use Plugin\Association\Sepa\Calendar;
use Plugin\Association\Sepa\Scheme;
use Plugin\Association\Sepa\Transaction;
use Plugin\Association\Sepa\Writer;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Translation\TranslatableMessage;

readonly class CollectionService
{
    public function __construct(
        private CollectionRepository $collections,
        private DebitRepository $debits,
        private AllocationRepository $allocations,
        private ChargeService $ledger,
        private MandateService $mandates,
        private NoticeService $notices,
        private Writer $writer,
        private Calendar $calendar,
        private Scheme $scheme,
        private ActivityService $activity,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {}

    public function today(): DateTimeImmutable
    {
        return $this->clock->now()->setTime(0, 0);
    }

    /**
     * @return list<Collection>
     */
    public function all(Organization $organization): array
    {
        return $this->collections->findForOrganization($organization);
    }

    public function find(Organization $organization, int $id): ?Collection
    {
        return $this->collections->findOneOfOrganization($organization, $id);
    }

    /**
     * @return list<Debit>
     */
    public function debitsOf(Charge $charge): array
    {
        return $this->debits->findForCharge($charge);
    }

    public function findDebit(Collection $collection, int $id): ?Debit
    {
        foreach ($collection->getDebits() as $debit) {
            if ($debit->getId() === $id) {
                return $debit;
            }
        }

        return null;
    }

    public function stateOf(Collection $collection): CollectionState
    {
        if ($collection->isExported()) {
            return CollectionState::Exported;
        }
        $debits = $collection->getDebits();
        foreach ($debits as $debit) {
            if (!$this->isNotified($debit)) {
                return CollectionState::Draft;
            }
        }

        return $debits === [] ? CollectionState::Draft : CollectionState::Notified;
    }

    public function isNotified(Debit $debit): bool
    {
        $notice = $debit->getNotice();

        return $notice !== null && $notice->isSent() && $notice->getAmount() === $debit->getAmount();
    }

    public function suggestedDueOn(Organization $organization): DateTimeImmutable
    {
        $days = $organization->getPreNotificationDays() + 2;
        $earliest = $this->today()->modify(sprintf('+%d days', $days));

        return $this->calendar->nextBusinessDay($earliest);
    }

    /**
     * @return list<TranslatableMessage>
     */
    public function createRefusals(Organization $organization, DateTimeImmutable $dueOn): array
    {
        $refusals = [];
        if (!$organization->collectsDebits()) {
            $refusals[] = new TranslatableMessage('association_admin_collections.refused_settings');
        }
        if (!$this->calendar->isBusinessDay($dueOn)) {
            $refusals[] = new TranslatableMessage('association_admin_collections.refused_holiday');
        }
        if ($dueOn <= $this->today()) {
            $refusals[] = new TranslatableMessage('association_admin_collections.refused_past');
        }

        return $refusals;
    }

    public function create(Organization $organization, DateTimeImmutable $dueOn, ?User $actor): Collection
    {
        $collection = new Collection($organization, $dueOn, $this->clock->now());
        $this->entityManager->persist($collection);
        $this->entityManager->flush();

        $pending = array_flip($this->debits->findPendingChargeIds($organization));
        $byPayer = [];
        foreach ($this->ledger->all($organization) as $row) {
            $charge = $row['charge'];
            $isCandidate = $row['state']->isOutstanding() && $row['open'] > 0 && $charge->getMethod() === PaymentMethod::Debit;
            if ($isCandidate && !isset($pending[(int) $charge->getId()])) {
                $byPayer[(int) $charge->getPayer()->getId()][] = $row;
            }
        }
        foreach ($byPayer as $rows) {
            $payer = $rows[0]['charge']->getPayer();
            $mandate = $this->mandates->usableFor($payer, $dueOn);
            if ($mandate === null) {
                continue;
            }
            $debit = new Debit(
                $collection,
                $payer,
                $mandate,
                sprintf('%s-%d-%d', $organization->getReferencePrefix(), (int) $collection->getId(), $payer->getMemberNumber()),
                $this->clock->now(),
            );
            $amount = 0;
            foreach ($rows as $row) {
                $debit->addCharge($row['charge']);
                $amount += $row['open'];
            }
            $debit->setAmount($amount);
        }
        $this->entityManager->flush();
        $this->log(FinanceChanged::COLLECTION_CREATED, $collection, $actor, count($collection->getDebits()));

        return $collection;
    }

    public function removeDebit(Debit $debit, ?User $actor): bool
    {
        $collection = $debit->getCollection();
        if ($collection->isExported()) {
            return false;
        }
        $collection->removeDebit($debit);
        $this->entityManager->flush();
        $this->log(FinanceChanged::COLLECTION_CREATED, $collection, $actor, count($collection->getDebits()));

        return true;
    }

    public function delete(Collection $collection, ?User $actor): bool
    {
        if ($collection->isExported()) {
            return false;
        }
        $this->log(FinanceChanged::COLLECTION_DELETED, $collection, $actor);
        $this->entityManager->remove($collection);
        $this->entityManager->flush();

        return true;
    }

    /**
     * @return array{mailed: int, letters: int}
     */
    public function preNotify(Collection $collection, ?User $actor): array
    {
        $counts = ['mailed' => 0, 'letters' => 0];
        if ($collection->isExported()) {
            return $counts;
        }
        foreach ($collection->getDebits() as $debit) {
            if ($debit->getNotice() !== null && $debit->getNotice()->getAmount() === $debit->getAmount()) {
                continue;
            }
            $notice = $this->notices->create(
                $debit->getPayer(),
                NoticeKind::PreNotification,
                $debit->getCharges(),
                $debit->getAmount(),
                $collection->getDueOn(),
            );
            $debit->setNotice($notice);
            $this->entityManager->flush();
            $mailed = $this->notices->send($notice, ['debit' => $debit]);
            $counts[$mailed ? 'mailed' : 'letters']++;
        }
        $this->notices->logSent($collection->getOrganization(), $counts['mailed'] + $counts['letters'], $actor);

        return $counts;
    }

    public function latestNoticeOn(Collection $collection): ?DateTimeImmutable
    {
        $latest = null;
        foreach ($collection->getDebits() as $debit) {
            $sentOn = $debit->getNotice()?->getSentOn();
            $latest = $sentOn !== null && ($latest === null || $sentOn > $latest) ? $sentOn : $latest;
        }

        return $latest;
    }

    /**
     * @return list<TranslatableMessage>
     */
    public function exportRefusals(Collection $collection): array
    {
        $organization = $collection->getOrganization();
        if ($collection->isExported()) {
            return [new TranslatableMessage('association_admin_collections.refused_exported')];
        }
        $refusals = [];
        if (!$organization->collectsDebits()) {
            $refusals[] = new TranslatableMessage('association_admin_collections.refused_settings');
        }
        if ($collection->getDebits() === []) {
            $refusals[] = new TranslatableMessage('association_admin_collections.refused_empty');
        }
        if ($this->stateOf($collection) !== CollectionState::Notified) {
            $refusals[] = new TranslatableMessage('association_admin_collections.refused_not_notified');
        }
        if (!$this->calendar->isBusinessDay($collection->getDueOn())) {
            $refusals[] = new TranslatableMessage('association_admin_collections.refused_holiday');
        }
        $latest = $this->latestNoticeOn($collection) ?? $this->today();
        $earliest = $latest->modify(sprintf('+%d days', $organization->getPreNotificationDays()));
        if ($collection->getDueOn() < $earliest) {
            $refusals[] = new TranslatableMessage('association_admin_collections.refused_notice_period', [
                '%days%' => $organization->getPreNotificationDays(),
                '%date%' => $earliest->format('Y-m-d'),
            ]);
        }
        foreach ($collection->getDebits() as $debit) {
            $mandate = $debit->getMandate();
            $iban = (string) $this->mandates->ibanOf($mandate);
            if (!$this->mandates->isEea($iban) && !$this->mandates->hasAddress($debit->getPayer())) {
                $refusals[] = new TranslatableMessage('association_admin_collections.refused_address', ['%number%' => $debit->getPayer()->getMemberNumber()]);
            }
            if ($this->mandates->stateOf($mandate, $collection->getDueOn())->value !== 'usable') {
                $refusals[] = new TranslatableMessage('association_admin_collections.refused_mandate', ['%number%' => $debit->getPayer()->getMemberNumber()]);
            }
        }

        return $refusals;
    }

    public function export(Collection $collection, ?User $actor): bool
    {
        if ($this->exportRefusals($collection) !== []) {
            return false;
        }

        $organization = $collection->getOrganization();
        $messageId = sprintf('%s-%d-%s', $organization->getReferencePrefix(), (int) $collection->getId(), $this->clock->now()->format('YmdHis'));
        $transactions = [];
        foreach ($collection->getDebits() as $debit) {
            $mandate = $debit->getMandate();
            $payer = $debit->getPayer();
            $sequence = $mandate->isUsed() ? SequenceType::Recurring : SequenceType::First;
            $debit->setSequence($sequence);
            $references = [];
            foreach ($debit->getCharges() as $charge) {
                $references[] = $charge->getReference();
            }
            $transactions[] = new Transaction(
                $debit->getEndToEndId(),
                $debit->getAmount(),
                $mandate->getReference(),
                $mandate->getSignedOn(),
                $sequence,
                $mandate->getHolder() !== '' ? $mandate->getHolder() : $payer->getDisplayName(),
                (string) $this->mandates->ibanOf($mandate),
                $mandate->getBic(),
                implode(' ', $references),
                $payer->getStreet(),
                $payer->getPostalCode(),
                $payer->getCity(),
            );
        }
        $file = $this->writer->write(
            new Batch(
                $messageId,
                $this->clock->now(),
                (string) ($organization->getCreditorName() ?? $organization->getName()),
                (string) $organization->getIban(),
                $organization->getBic(),
                (string) $organization->getCreditorId(),
                $collection->getDueOn(),
                $transactions,
            ),
        );

        $this->entityManager->wrapInTransaction(function () use ($collection, $messageId, $file, $actor): void {
            $collection->freeze($messageId, $file, $this->clock->now(), (string) $actor?->getName());
            foreach ($collection->getDebits() as $debit) {
                $debit->getMandate()->markUsed($collection->getDueOn());
            }
            $this->entityManager->flush();
        });
        $this->log(FinanceChanged::COLLECTION_EXPORTED, $collection, $actor, count($collection->getDebits()));

        return true;
    }

    public function confirmBooked(Collection $collection, ?User $actor): bool
    {
        if (!$collection->isExported() || $collection->getBookedOn() !== null) {
            return false;
        }
        foreach ($collection->getDebits() as $debit) {
            if ($debit->getSettledOn() === null && $debit->getReturnedOn() === null) {
                $this->settle($debit, $collection->getDueOn(), null);
            }
        }
        $collection->setBookedOn($collection->getDueOn());
        $this->entityManager->flush();
        $this->log(FinanceChanged::COLLECTION_BOOKED, $collection, $actor);

        return true;
    }

    public function settle(Debit $debit, DateTimeImmutable $bookedOn, ?BankEntry $entry): void
    {
        if ($debit->getSettledOn() !== null) {
            return;
        }
        $credited = $this->ledger->credited($debit->getCollection()->getOrganization());
        $remaining = $debit->getAmount();
        $charges = $debit->getCharges();
        foreach ($charges as $index => $charge) {
            $isLast = $index === (count($charges) - 1);
            $share = $isLast ? $remaining : min($remaining, max(0, $this->ledger->openOf($charge, $credited)));
            if ($share > 0) {
                $this->ledger->allocate($charge, $share, $bookedOn, AllocationSource::Debit, $entry, $debit);
                $remaining -= $share;
            }
        }
        $debit->setSettledOn($bookedOn);
    }

    public function returnDebit(Debit $debit, DateTimeImmutable $returnedOn, string $reason, ?BankEntry $entry, ?User $actor): int
    {
        if ($debit->getReturnedOn() !== null) {
            return 0;
        }
        if ($debit->getSettledOn() === null) {
            $this->settle($debit, $debit->getCollection()->getDueOn(), null);
            $this->entityManager->flush();
        }
        $reversed = 0;
        foreach ($this->allocations->findForDebit($debit) as $allocation) {
            if ($allocation->getAmount() <= 0) {
                continue;
            }
            $return = $this->ledger->allocate($allocation->getCharge(), -$allocation->getAmount(), $returnedOn, AllocationSource::Debit, $entry, $debit);
            $return->setReturnReason($reason);
            $reversed += $allocation->getAmount();
        }
        $debit->markReturned($returnedOn, $reason);
        if ($this->scheme->makesUnusable($reason)) {
            $debit->getMandate()->markUnusable($returnedOn, strtoupper($reason));
        }
        $this->entityManager->flush();
        $this->activity->log(FinanceChanged::TYPE, $actor, [
            'change' => FinanceChanged::DEBIT_RETURNED,
            'id' => (int) $debit->getId(),
            'member_number' => $debit->getPayer()->getMemberNumber(),
        ]);

        return $reversed;
    }

    public function debitByEndToEndId(Organization $organization, string $endToEndId): ?Debit
    {
        return $this->debits->findOneByEndToEndId($organization, $endToEndId);
    }

    /**
     * @return list<Collection>
     */
    public function dueSoon(Organization $organization, int $days): array
    {
        $today = $this->today();

        return $this->collections->findDueBetween($organization, $today, $today->modify(sprintf('+%d days', $days)));
    }

    private function log(string $change, Collection $collection, ?User $actor, ?int $count = null): void
    {
        $meta = ['change' => $change, 'id' => (int) $collection->getId()];
        if ($count !== null) {
            $meta['count'] = $count;
        }
        $this->activity->log(FinanceChanged::TYPE, $actor, $meta);
    }
}
