<?php declare(strict_types=1);

namespace Plugin\Association\Portability;

use App\Portability\ImportContext;
use App\Portability\Outcome;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Entity\Allocation;
use Plugin\Association\Entity\AllocationSource;
use Plugin\Association\Entity\BankEntry;
use Plugin\Association\Entity\Charge;
use Plugin\Association\Entity\ChargeKind;
use Plugin\Association\Entity\Debit;
use Plugin\Association\Entity\DeliveryChannel;
use Plugin\Association\Entity\DuesRun;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Notice;
use Plugin\Association\Entity\NoticeKind;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\PaymentMethod;
use Plugin\Association\Repository\ChargeRepository;
use Plugin\Association\Repository\NoticeRepository;

readonly class FinanceRecords
{
    public const string KIND_CHARGES = 'association_charges';
    public const string KIND_NOTICES = 'association_finance_notices';

    private const string DATE = '!Y-m-d';

    public function __construct(
        private ChargeRepository $charges,
        private NoticeRepository $notices,
        private EntityManagerInterface $em,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function export(Organization $organization): array
    {
        return [
            'charges' => array_map($this->chargeRow(...), $this->charges->findBy(['organization' => $organization], ['id' => 'ASC'])),
            'finance_notices' => array_map($this->noticeRow(...), $this->notices->findBy(['organization' => $organization], ['id' => 'ASC'])),
        ];
    }

    /**
     * @param array<array-key, mixed> $rows
     * @return array<int, array<array-key, mixed>> charge object id => its archive row, for the charges created
     */
    public function import(array $rows, Organization $organization, ImportContext $context): array
    {
        $created = [];
        foreach ($this->rowsOf($rows, 'charges') as $row) {
            $charge = $this->importCharge($row, $organization, $context);
            if ($charge !== null) {
                $created[spl_object_id($charge)] = $row;
            }
        }
        foreach ($this->rowsOf($rows, 'charges') as $row) {
            $charge = $context->resolveRef(Charge::class, $row['ref'] ?? null);
            $corrects = $context->resolveRef(Charge::class, $row['corrects_ref'] ?? null);
            if ($charge instanceof Charge && isset($created[spl_object_id($charge)]) && $corrects instanceof Charge) {
                $charge->setCorrects($corrects);
            }
        }
        if ($created !== []) {
            $this->em->flush();
        }
        foreach ($this->rowsOf($rows, 'finance_notices') as $row) {
            $this->importNotice($row, $organization, $context);
        }

        return $created;
    }

    /**
     * @param array<int, array<array-key, mixed>> $created charge object id => its archive row
     */
    public function importAllocationsOf(array $created, ImportContext $context): void
    {
        foreach ($created as $id => $row) {
            $charge = $context->resolveRef(Charge::class, $row['ref'] ?? null);
            if ($charge instanceof Charge && spl_object_id($charge) === $id) {
                $this->importAllocations($charge, is_array($row['allocations'] ?? null) ? $row['allocations'] : [], $context);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function chargeRow(Charge $charge): array
    {
        $allocations = [];
        foreach ($charge->getAllocations() as $allocation) {
            $allocations[] = [
                'amount' => $allocation->getAmount(),
                'booked_on' => $allocation->getBookedOn()->format('Y-m-d'),
                'source' => $allocation->getSource()->value,
                'entry_ref' => $allocation->getEntry()?->getId(),
                'debit_ref' => $allocation->getDebit()?->getId(),
                'return_reason' => $allocation->getReturnReason(),
                'note' => $allocation->getNote(),
                'created_at' => $allocation->getCreatedAt()->format(DateTimeInterface::ATOM),
            ];
        }

        return [
            'ref' => $charge->getId(),
            'member_ref' => $charge->getMember()->getId(),
            'payer_ref' => $charge->getPayer()->getId(),
            'run_ref' => $charge->getRun()?->getId(),
            'kind' => $charge->getKind()->value,
            'reference' => $charge->getReference(),
            'description' => $charge->getDescription(),
            'amount' => $charge->getAmount(),
            'currency' => $charge->getCurrency(),
            'period_start' => $charge->getPeriodStart()?->format('Y-m-d'),
            'period_end' => $charge->getPeriodEnd()?->format('Y-m-d'),
            'due_on' => $charge->getDueOn()->format('Y-m-d'),
            'method' => $charge->getMethod()->value,
            'corrects_ref' => $charge->getCorrects()?->getId(),
            'note' => $charge->getNote(),
            'allocations' => $allocations,
            'created_at' => $charge->getCreatedAt()->format(DateTimeInterface::ATOM),
        ];
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function importCharge(array $row, Organization $organization, ImportContext $context): ?Charge
    {
        $ref = $row['ref'] ?? null;
        $member = $context->resolveRef(Member::class, $row['member_ref'] ?? null);
        $payer = $context->resolveRef(Member::class, $row['payer_ref'] ?? null);
        $kind = ChargeKind::tryFrom((string) ($row['kind'] ?? ''));
        $method = PaymentMethod::tryFrom((string) ($row['method'] ?? ''));
        $reference = (string) ($row['reference'] ?? '');
        $dueOn = $this->date($row['due_on'] ?? null);
        $isComplete = $member instanceof Member && $payer instanceof Member && $kind !== null && $method !== null && $dueOn !== null;
        if (!is_int($ref) && !is_string($ref) || !$isComplete || $reference === '') {
            $context->count(self::KIND_CHARGES, Outcome::Dropped);

            return null;
        }
        $existing = $organization->getId() === null ? null : $this->charges->findOneByReference($organization, $reference);
        if ($existing instanceof Charge) {
            $context->mapRef(Charge::class, $ref, $existing);
            $context->count(self::KIND_CHARGES, Outcome::Matched);

            return null;
        }

        $charge = new Charge(
            $member,
            $payer,
            $kind,
            $reference,
            (string) ($row['description'] ?? ''),
            (int) ($row['amount'] ?? 0),
            $dueOn,
            $method,
            $this->timestamp($row['created_at'] ?? null),
        );
        $charge->restoreCurrency((string) ($row['currency'] ?? $organization->getCurrency()));
        $run = $context->resolveRef(DuesRun::class, $row['run_ref'] ?? null);
        $charge->setRun($run instanceof DuesRun ? $run : null);
        $charge->setPeriod($this->date($row['period_start'] ?? null), $this->date($row['period_end'] ?? null));
        $charge->setNote($this->text($row['note'] ?? null));
        $this->em->persist($charge);
        $context->mapRef(Charge::class, $ref, $charge);
        $context->count(self::KIND_CHARGES, Outcome::Created);

        return $charge;
    }

    /**
     * @param array<array-key, mixed> $rows
     */
    private function importAllocations(Charge $charge, array $rows, ImportContext $context): void
    {
        foreach ($rows as $row) {
            $source = is_array($row) ? AllocationSource::tryFrom((string) ($row['source'] ?? '')) : null;
            $bookedOn = is_array($row) ? $this->date($row['booked_on'] ?? null) : null;
            if (!is_array($row) || $source === null || $bookedOn === null) {
                continue;
            }
            $allocation = new Allocation($charge, (int) ($row['amount'] ?? 0), $bookedOn, $source, $this->timestamp($row['created_at'] ?? null));
            $entry = $context->resolveRef(BankEntry::class, $row['entry_ref'] ?? null);
            $allocation->setEntry($entry instanceof BankEntry ? $entry : null);
            $debit = $context->resolveRef(Debit::class, $row['debit_ref'] ?? null);
            $allocation->setDebit($debit instanceof Debit ? $debit : null);
            $allocation->setReturnReason($this->text($row['return_reason'] ?? null));
            $allocation->setNote($this->text($row['note'] ?? null));
            $this->em->persist($allocation);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function noticeRow(Notice $notice): array
    {
        $chargeRefs = [];
        foreach ($notice->getCharges() as $charge) {
            $chargeRefs[] = $charge->getId();
        }

        return [
            'ref' => $notice->getId(),
            'payer_ref' => $notice->getPayer()->getId(),
            'kind' => $notice->getKind()->value,
            'level' => $notice->getLevel(),
            'run_ref' => $notice->getRun()?->getId(),
            'charge_refs' => $chargeRefs,
            'amount' => $notice->getAmount(),
            'due_on' => $notice->getDueOn()->format('Y-m-d'),
            'channel' => $notice->getChannel()->value,
            'sent_on' => $notice->getSentOn()?->format('Y-m-d'),
            'created_at' => $notice->getCreatedAt()->format(DateTimeInterface::ATOM),
        ];
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function importNotice(array $row, Organization $organization, ImportContext $context): void
    {
        $ref = $row['ref'] ?? null;
        $payer = $context->resolveRef(Member::class, $row['payer_ref'] ?? null);
        $kind = NoticeKind::tryFrom((string) ($row['kind'] ?? ''));
        $channel = DeliveryChannel::tryFrom((string) ($row['channel'] ?? ''));
        $dueOn = $this->date($row['due_on'] ?? null);
        if (!is_int($ref) && !is_string($ref) || !$payer instanceof Member || $kind === null || $channel === null || $dueOn === null) {
            $context->count(self::KIND_NOTICES, Outcome::Dropped);

            return;
        }
        $level = (int) ($row['level'] ?? 0);
        $existing = $payer->getId() === null
            ? null
            : $this->notices->findOneBy(['organization' => $organization, 'payer' => $payer, 'kind' => $kind, 'level' => $level, 'dueOn' => $dueOn]);
        if ($existing instanceof Notice) {
            $context->mapRef(Notice::class, $ref, $existing);
            $context->count(self::KIND_NOTICES, Outcome::Matched);

            return;
        }

        $charges = [];
        foreach (is_array($row['charge_refs'] ?? null) ? $row['charge_refs'] : [] as $chargeRef) {
            $charge = $context->resolveRef(Charge::class, $chargeRef);
            if ($charge instanceof Charge) {
                $charges[] = $charge;
            }
        }
        $notice = new Notice($payer, $kind, $charges, (int) ($row['amount'] ?? 0), $dueOn, $channel, $this->timestamp($row['created_at'] ?? null));
        $notice->setLevel($level);
        $run = $context->resolveRef(DuesRun::class, $row['run_ref'] ?? null);
        $notice->setRun($run instanceof DuesRun ? $run : null);
        $sentOn = $this->date($row['sent_on'] ?? null);
        if ($sentOn !== null) {
            $notice->markSent($sentOn);
        }
        $this->em->persist($notice);
        $context->mapRef(Notice::class, $ref, $notice);
        $context->count(self::KIND_NOTICES, Outcome::Created);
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
