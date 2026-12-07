<?php declare(strict_types=1);

namespace Plugin\Association\Portability;

use App\Portability\ImportContext;
use App\Portability\Outcome;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Entity\BankEntry;
use Plugin\Association\Entity\BankStatement;
use Plugin\Association\Entity\Charge;
use Plugin\Association\Entity\Collection;
use Plugin\Association\Entity\Debit;
use Plugin\Association\Entity\EntryAssignment;
use Plugin\Association\Entity\Mandate;
use Plugin\Association\Entity\MandateChannel;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Notice;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\SequenceType;
use Plugin\Association\Repository\BankEntryRepository;
use Plugin\Association\Repository\BankStatementRepository;
use Plugin\Association\Repository\CollectionRepository;
use Plugin\Association\Repository\MandateRepository;
use Plugin\Association\Security\FinanceCipher;

readonly class SepaRecords
{
    public const string KIND_MANDATES = 'association_mandates';
    public const string KIND_COLLECTIONS = 'association_collections';
    public const string KIND_STATEMENTS = 'association_bank_statements';
    public const string KIND_ENTRIES = 'association_bank_entries';

    private const string DATE = '!Y-m-d';

    public function __construct(
        private MandateRepository $mandates,
        private CollectionRepository $collections,
        private BankStatementRepository $statements,
        private BankEntryRepository $entries,
        private FinanceCipher $cipher,
        private EntityManagerInterface $em,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function export(Organization $organization): array
    {
        return [
            'mandates' => array_map($this->mandateRow(...), $this->mandates->findBy(['organization' => $organization], ['id' => 'ASC'])),
            'bank_statements' => array_map(
                static fn(BankStatement $statement): array => [
                    'ref' => $statement->getId(),
                    'account' => $statement->getAccount(),
                    'format' => $statement->getFormat(),
                    'from_on' => $statement->getFromOn()?->format('Y-m-d'),
                    'to_on' => $statement->getToOn()?->format('Y-m-d'),
                    'checksum' => $statement->getChecksum(),
                    'counts' => [$statement->getEntryCount(), $statement->getNewCount(), $statement->getDuplicateCount(), $statement->getRefusedCount()],
                    'imported_by' => $statement->getImportedBy(),
                    'imported_at' => $statement->getImportedAt()->format(DateTimeInterface::ATOM),
                ],
                $this->statements->findBy(['organization' => $organization], ['id' => 'ASC']),
            ),
            'bank_entries' => array_map($this->entryRow(...), $this->entries->findBy(['organization' => $organization], ['id' => 'ASC'])),
            'collections' => array_map($this->collectionRow(...), $this->collections->findBy(['organization' => $organization], ['id' => 'ASC'])),
        ];
    }

    /**
     * @param array<array-key, mixed> $rows
     */
    public function import(array $rows, Organization $organization, ImportContext $context): void
    {
        foreach ($this->rowsOf($rows, 'mandates') as $row) {
            $this->importMandate($row, $organization, $context);
        }
        foreach ($this->rowsOf($rows, 'bank_statements') as $row) {
            $this->importStatement($row, $organization, $context);
        }
        foreach ($this->rowsOf($rows, 'bank_entries') as $row) {
            $this->importEntry($row, $organization, $context);
        }
        foreach ($this->rowsOf($rows, 'collections') as $row) {
            $this->importCollection($row, $organization, $context);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function mandateRow(Mandate $mandate): array
    {
        return [
            'ref' => $mandate->getId(),
            'payer_ref' => $mandate->getPayer()->getId(),
            'reference' => $mandate->getReference(),
            'signed_on' => $mandate->getSignedOn()->format('Y-m-d'),
            'holder' => $mandate->getHolder(),
            'iban' => $this->cipher->ibanOf($mandate),
            'bic' => $mandate->getBic(),
            'channel' => $mandate->getChannel()->value,
            'first_used_on' => $mandate->getFirstUsedOn()?->format('Y-m-d'),
            'last_used_on' => $mandate->getLastUsedOn()?->format('Y-m-d'),
            'revoked_on' => $mandate->getRevokedOn()?->format('Y-m-d'),
            'revoke_reason' => $mandate->getRevokeReason(),
            'unusable_on' => $mandate->getUnusableOn()?->format('Y-m-d'),
            'unusable_reason' => $mandate->getUnusableReason(),
            'created_at' => $mandate->getCreatedAt()->format(DateTimeInterface::ATOM),
        ];
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function importMandate(array $row, Organization $organization, ImportContext $context): void
    {
        $ref = $row['ref'] ?? null;
        $payer = $context->resolveRef(Member::class, $row['payer_ref'] ?? null);
        $reference = (string) ($row['reference'] ?? '');
        $signedOn = $this->date($row['signed_on'] ?? null);
        $channel = MandateChannel::tryFrom((string) ($row['channel'] ?? ''));
        if (!is_int($ref) && !is_string($ref) || !$payer instanceof Member || $reference === '' || $signedOn === null || $channel === null) {
            $context->count(self::KIND_MANDATES, Outcome::Dropped);

            return;
        }
        $existing = $organization->getId() === null ? null : $this->mandates->findOneByReference($organization, $reference);
        if ($existing instanceof Mandate) {
            $context->mapRef(Mandate::class, $ref, $existing);
            $context->count(self::KIND_MANDATES, Outcome::Matched);

            return;
        }

        $mandate = new Mandate($payer, $reference, $signedOn, $channel, $this->timestamp($row['created_at'] ?? null));
        $mandate->setHolder((string) ($row['holder'] ?? ''));
        $this->cipher->setIban($mandate, $this->text($row['iban'] ?? null));
        $mandate->setBic($this->text($row['bic'] ?? null));
        $mandate->restoreUse($this->date($row['first_used_on'] ?? null), $this->date($row['last_used_on'] ?? null));
        $revokedOn = $this->date($row['revoked_on'] ?? null);
        if ($revokedOn !== null) {
            $mandate->revoke($revokedOn, (string) ($row['revoke_reason'] ?? ''));
        }
        $unusableOn = $this->date($row['unusable_on'] ?? null);
        if ($unusableOn !== null) {
            $mandate->markUnusable($unusableOn, (string) ($row['unusable_reason'] ?? ''));
        }
        $this->em->persist($mandate);
        $context->mapRef(Mandate::class, $ref, $mandate);
        $context->count(self::KIND_MANDATES, Outcome::Created);
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function importStatement(array $row, Organization $organization, ImportContext $context): void
    {
        $ref = $row['ref'] ?? null;
        $checksum = (string) ($row['checksum'] ?? '');
        if (!is_int($ref) && !is_string($ref) || $checksum === '') {
            $context->count(self::KIND_STATEMENTS, Outcome::Dropped);

            return;
        }
        $existing = $organization->getId() === null ? null : $this->statements->findOneByChecksum($organization, $checksum);
        if ($existing instanceof BankStatement) {
            $context->mapRef(BankStatement::class, $ref, $existing);
            $context->count(self::KIND_STATEMENTS, Outcome::Matched);

            return;
        }

        $statement = new BankStatement(
            $organization,
            (string) ($row['account'] ?? ''),
            (string) ($row['format'] ?? ''),
            $this->date($row['from_on'] ?? null),
            $this->date($row['to_on'] ?? null),
            $checksum,
            (string) ($row['imported_by'] ?? ''),
            $this->timestamp($row['imported_at'] ?? null),
        );
        $counts = is_array($row['counts'] ?? null) ? array_values($row['counts']) : [];
        $statement->recordCounts((int) ($counts[0] ?? 0), (int) ($counts[1] ?? 0), (int) ($counts[2] ?? 0), (int) ($counts[3] ?? 0));
        $this->em->persist($statement);
        $context->mapRef(BankStatement::class, $ref, $statement);
        $context->count(self::KIND_STATEMENTS, Outcome::Created);
    }

    /**
     * @return array<string, mixed>
     */
    private function entryRow(BankEntry $entry): array
    {
        return [
            'ref' => $entry->getId(),
            'statement_ref' => $entry->getStatement()?->getId(),
            'fingerprint' => $entry->getFingerprint(),
            'bank_reference' => $entry->getBankReference(),
            'booked_on' => $entry->getBookedOn()->format('Y-m-d'),
            'value_on' => $entry->getValueOn()?->format('Y-m-d'),
            'amount' => $entry->getAmount(),
            'currency' => $entry->getCurrency(),
            'counterparty_name' => $entry->getCounterpartyName(),
            'counterparty_iban' => $this->cipher->counterpartyIbanOf($entry),
            'remittance' => $entry->getRemittance(),
            'end_to_end_id' => $entry->getEndToEndId(),
            'mandate_reference' => $entry->getMandateReference(),
            'return_reason' => $entry->getReturnReason(),
            'reversal' => $entry->isReversal(),
            'assignment' => $entry->getAssignment()?->value,
            'suggested_payer_ref' => $entry->getSuggestedPayer()?->getId(),
            'suggested_charge_refs' => $entry->getSuggestedCharges(),
            'created_at' => $entry->getCreatedAt()->format(DateTimeInterface::ATOM),
        ];
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function importEntry(array $row, Organization $organization, ImportContext $context): void
    {
        $ref = $row['ref'] ?? null;
        $fingerprint = (string) ($row['fingerprint'] ?? '');
        $bookedOn = $this->date($row['booked_on'] ?? null);
        if (!is_int($ref) && !is_string($ref) || $fingerprint === '' || $bookedOn === null) {
            $context->count(self::KIND_ENTRIES, Outcome::Dropped);

            return;
        }
        $existing = $organization->getId() === null ? null : $this->entries->findOneBy(['organization' => $organization, 'fingerprint' => $fingerprint]);
        if ($existing instanceof BankEntry) {
            $context->mapRef(BankEntry::class, $ref, $existing);
            $context->count(self::KIND_ENTRIES, Outcome::Matched);

            return;
        }

        $statement = $context->resolveRef(BankStatement::class, $row['statement_ref'] ?? null);
        $entry = new BankEntry(
            $organization,
            $statement instanceof BankStatement ? $statement : null,
            $fingerprint,
            $bookedOn,
            (int) ($row['amount'] ?? 0),
            (string) ($row['currency'] ?? $organization->getCurrency()),
            $this->timestamp($row['created_at'] ?? null),
        );
        $entry->setBankReference($this->text($row['bank_reference'] ?? null));
        $entry->setValueOn($this->date($row['value_on'] ?? null));
        $entry->setCounterpartyName($this->text($row['counterparty_name'] ?? null));
        $this->cipher->setCounterpartyIban($entry, $this->text($row['counterparty_iban'] ?? null));
        $entry->setRemittance($this->text($row['remittance'] ?? null));
        $entry->setEndToEndId($this->text($row['end_to_end_id'] ?? null));
        $entry->setMandateReference($this->text($row['mandate_reference'] ?? null));
        $entry->setReturnReason($this->text($row['return_reason'] ?? null));
        $entry->setReversal((bool) ($row['reversal'] ?? false));
        $assignment = EntryAssignment::tryFrom((string) ($row['assignment'] ?? ''));
        if ($assignment !== null) {
            $entry->assign($assignment);
        } else {
            $payer = $context->resolveRef(Member::class, $row['suggested_payer_ref'] ?? null);
            $entry->suggest($payer instanceof Member ? $payer : null, $this->chargeIds($row['suggested_charge_refs'] ?? null, $context));
        }
        $this->em->persist($entry);
        $context->mapRef(BankEntry::class, $ref, $entry);
        $context->count(self::KIND_ENTRIES, Outcome::Created);
    }

    /**
     * @return list<int>
     */
    private function chargeIds(mixed $refs, ImportContext $context): array
    {
        $ids = [];
        foreach (is_array($refs) ? $refs : [] as $ref) {
            $charge = $context->resolveRef(Charge::class, $ref);
            if ($charge instanceof Charge && $charge->getId() !== null) {
                $ids[] = $charge->getId();
            }
        }

        return $ids;
    }

    /**
     * @return array<string, mixed>
     */
    private function collectionRow(Collection $collection): array
    {
        $debits = [];
        foreach ($collection->getDebits() as $debit) {
            $debits[] = [
                'ref' => $debit->getId(),
                'payer_ref' => $debit->getPayer()->getId(),
                'mandate_ref' => $debit->getMandate()->getId(),
                'amount' => $debit->getAmount(),
                'end_to_end_id' => $debit->getEndToEndId(),
                'sequence' => $debit->getSequence()?->value,
                'charge_refs' => array_map(static fn(Charge $charge): ?int => $charge->getId(), $debit->getCharges()),
                'notice_ref' => $debit->getNotice()?->getId(),
                'settled_on' => $debit->getSettledOn()?->format('Y-m-d'),
                'returned_on' => $debit->getReturnedOn()?->format('Y-m-d'),
                'return_reason' => $debit->getReturnReason(),
                'created_at' => $debit->getCreatedAt()->format(DateTimeInterface::ATOM),
            ];
        }

        return [
            'ref' => $collection->getId(),
            'due_on' => $collection->getDueOn()->format('Y-m-d'),
            'message_id' => $collection->getMessageId(),
            'file' => $collection->getFile(),
            'checksum' => $collection->getChecksum(),
            'exported_at' => $collection->getExportedAt()?->format(DateTimeInterface::ATOM),
            'exported_by' => $collection->getExportedBy(),
            'booked_on' => $collection->getBookedOn()?->format('Y-m-d'),
            'debits' => $debits,
            'created_at' => $collection->getCreatedAt()->format(DateTimeInterface::ATOM),
        ];
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function importCollection(array $row, Organization $organization, ImportContext $context): void
    {
        $ref = $row['ref'] ?? null;
        $dueOn = $this->date($row['due_on'] ?? null);
        $file = $this->text($row['file'] ?? null);
        $isTampered = $file !== null && !hash_equals((string) ($row['checksum'] ?? ''), hash('sha256', $file));
        if (!is_int($ref) && !is_string($ref) || $dueOn === null || $isTampered) {
            $context->count(self::KIND_COLLECTIONS, Outcome::Dropped);

            return;
        }
        $messageId = $this->text($row['message_id'] ?? null);
        $existing = $organization->getId() === null
            ? null
            : $this->collections->findOneBy(['organization' => $organization, 'dueOn' => $dueOn, 'messageId' => $messageId]);
        if ($existing instanceof Collection) {
            $context->mapRef(Collection::class, $ref, $existing);
            $context->count(self::KIND_COLLECTIONS, Outcome::Matched);

            return;
        }

        $collection = new Collection($organization, $dueOn, $this->timestamp($row['created_at'] ?? null));
        foreach (is_array($row['debits'] ?? null) ? $row['debits'] : [] as $debitRow) {
            if (is_array($debitRow)) {
                $this->importDebit($collection, $debitRow, $context);
            }
        }
        if ($file !== null && $messageId !== null) {
            $collection->restoreFrozen(
                $messageId,
                $file,
                (string) $row['checksum'],
                $this->timestamp($row['exported_at'] ?? null),
                (string) ($row['exported_by'] ?? ''),
            );
        }
        $collection->setBookedOn($this->date($row['booked_on'] ?? null));
        $this->em->persist($collection);
        $context->mapRef(Collection::class, $ref, $collection);
        $context->count(self::KIND_COLLECTIONS, Outcome::Created);
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function importDebit(Collection $collection, array $row, ImportContext $context): void
    {
        $payer = $context->resolveRef(Member::class, $row['payer_ref'] ?? null);
        $mandate = $context->resolveRef(Mandate::class, $row['mandate_ref'] ?? null);
        $endToEndId = (string) ($row['end_to_end_id'] ?? '');
        if (!$payer instanceof Member || !$mandate instanceof Mandate || $endToEndId === '') {
            return;
        }
        $debit = new Debit($collection, $payer, $mandate, $endToEndId, $this->timestamp($row['created_at'] ?? null));
        $debit->setAmount((int) ($row['amount'] ?? 0));
        $debit->setSequence(SequenceType::tryFrom((string) ($row['sequence'] ?? '')));
        foreach (is_array($row['charge_refs'] ?? null) ? $row['charge_refs'] : [] as $chargeRef) {
            $charge = $context->resolveRef(Charge::class, $chargeRef);
            if ($charge instanceof Charge) {
                $debit->addCharge($charge);
            }
        }
        $notice = $context->resolveRef(Notice::class, $row['notice_ref'] ?? null);
        $debit->setNotice($notice instanceof Notice ? $notice : null);
        $debit->setSettledOn($this->date($row['settled_on'] ?? null));
        $returnedOn = $this->date($row['returned_on'] ?? null);
        if ($returnedOn !== null) {
            $debit->markReturned($returnedOn, (string) ($row['return_reason'] ?? ''));
        }
        $collection->addDebit($debit);
        $ref = $row['ref'] ?? null;
        if (is_int($ref) || is_string($ref)) {
            $context->mapRef(Debit::class, $ref, $debit);
        }
    }

    /**
     * @param array<array-key, mixed> $rows
     * @return list<array<array-key, mixed>>
     */
    private function rowsOf(array $rows, string $key): array
    {
        $group = $rows[$key] ?? [];
        if (!is_array($group)) {
            return [];
        }

        return array_values(array_filter($group, is_array(...)));
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    private function date(mixed $value): ?DateTimeImmutable
    {
        $date = is_string($value) ? DateTimeImmutable::createFromFormat(self::DATE, $value) : false;

        return $date === false ? null : $date;
    }

    private function timestamp(mixed $value): DateTimeImmutable
    {
        $date = is_string($value) ? DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, $value) : false;

        return $date === false ? new DateTimeImmutable() : $date;
    }
}
