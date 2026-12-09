<?php declare(strict_types=1);

namespace Plugin\Association\Portability;

use App\Portability\ImportContext;
use App\Portability\Outcome;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Entity\AgeReference;
use Plugin\Association\Entity\BillingPeriod;
use Plugin\Association\Entity\DuesRate;
use Plugin\Association\Entity\DuesRun;
use Plugin\Association\Entity\DuesSchedule;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\MembershipType;
use Plugin\Association\Entity\Office;
use Plugin\Association\Entity\OfficeAccess;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\ProRata;
use Plugin\Association\Entity\Resolution;
use Plugin\Association\Repository\DuesRunRepository;
use Plugin\Association\Repository\DuesScheduleRepository;
use Plugin\Association\Repository\MemberRepository;
use Plugin\Association\Repository\OfficeRepository;
use Plugin\Association\Repository\ResolutionRepository;
use Plugin\Association\Security\FinanceCipher;

readonly class DuesRecords
{
    public const string KIND_SCHEDULES = 'association_dues_schedules';
    public const string KIND_RUNS = 'association_dues_runs';

    private const string DATE = '!Y-m-d';

    public function __construct(
        private DuesScheduleRepository $schedules,
        private DuesRunRepository $runs,
        private MemberRepository $members,
        private OfficeRepository $offices,
        private ResolutionRepository $resolutions,
        private FinanceCipher $cipher,
        private EntityManagerInterface $em,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function export(Organization $organization): array
    {
        return [
            'finance_settings' => [$this->settings($organization)],
            'dues_schedules' => array_map($this->scheduleRow(...), $this->schedules->findBy(['organization' => $organization], ['id' => 'ASC'])),
            'dues_runs' => array_map(
                static fn(DuesRun $run): array => [
                    'ref' => $run->getId(),
                    'schedule_ref' => $run->getSchedule()->getId(),
                    'period_start' => $run->getPeriodStart()->format('Y-m-d'),
                    'period_end' => $run->getPeriodEnd()->format('Y-m-d'),
                    'due_on' => $run->getDueOn()->format('Y-m-d'),
                    'exclusions' => $run->getExclusions(),
                    'issued_at' => $run->getIssuedAt()?->format(DateTimeInterface::ATOM),
                    'issued_by' => $run->getIssuedBy(),
                    'created_at' => $run->getCreatedAt()->format(DateTimeInterface::ATOM),
                ],
                $this->runs->findBy(['organization' => $organization], ['id' => 'ASC']),
            ),
            'office_finance_access' => $this->officeAccess($organization),
            'birth_dates' => $this->birthDates($organization),
        ];
    }

    /**
     * @param array<array-key, mixed> $rows
     */
    public function import(array $rows, Organization $organization, ImportContext $context): void
    {
        $settings = $this->rowsOf($rows, 'finance_settings')[0] ?? null;
        $isUnset = $organization->getCreditorId() === null && $organization->getIban() === null;
        if ($settings !== null && $isUnset) {
            $this->applySettings($organization, $settings);
            $this->applyOfficeAccess($this->rowsOf($rows, 'office_finance_access'), $context);
        }
        foreach ($this->rowsOf($rows, 'dues_schedules') as $row) {
            $this->importSchedule($row, $organization, $context);
        }
        foreach ($this->rowsOf($rows, 'dues_runs') as $row) {
            $this->importRun($row, $context);
        }
        foreach ($this->rowsOf($rows, 'birth_dates') as $row) {
            $member = $context->resolveRef(Member::class, $row['member_ref'] ?? null);
            if ($member instanceof Member) {
                $this->cipher->setBirthDate($member, $this->date($row['birth_date'] ?? null));
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function settings(Organization $organization): array
    {
        return [
            'postal_address' => $organization->getPostalAddress(),
            'currency' => $organization->getCurrency(),
            'creditor_id' => $organization->getCreditorId(),
            'creditor_name' => $organization->getCreditorName(),
            'iban' => $organization->getIban(),
            'bic' => $organization->getBic(),
            'reference_prefix' => $organization->getReferencePrefix(),
            'pre_notification_days' => $organization->getPreNotificationDays(),
            'online_mandates' => $organization->isOnlineMandates(),
            'dunning_levels' => $organization->getDunningLevels(),
            'dunning_days' => $organization->getDunningDays(),
            'dunning_fees' => $organization->getDunningFees(),
            'machine_receipts_notified_on' => $organization->getMachineReceiptsNotifiedOn()?->format('Y-m-d'),
        ];
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function applySettings(Organization $organization, array $row): void
    {
        $organization->setPostalAddress($this->text($row['postal_address'] ?? null));
        $organization->setCurrency((string) ($row['currency'] ?? 'EUR'));
        $organization->setCreditorId($this->text($row['creditor_id'] ?? null));
        $organization->setCreditorName($this->text($row['creditor_name'] ?? null));
        $organization->setIban($this->text($row['iban'] ?? null));
        $organization->setBic($this->text($row['bic'] ?? null));
        $organization->setReferencePrefix((string) ($row['reference_prefix'] ?? 'M'));
        $organization->setPreNotificationDays((int) ($row['pre_notification_days'] ?? $organization->getPreNotificationDays()));
        $organization->setOnlineMandates((bool) ($row['online_mandates'] ?? false));
        $organization->setDunningLevels((int) ($row['dunning_levels'] ?? $organization->getDunningLevels()));
        $organization->setDunningDays((int) ($row['dunning_days'] ?? $organization->getDunningDays()));
        $fees = [];
        foreach (is_array($row['dunning_fees'] ?? null) ? $row['dunning_fees'] : [] as $fee) {
            $fees[] = (int) $fee;
        }
        $organization->setDunningFees($fees);
        $organization->setMachineReceiptsNotifiedOn($this->date($row['machine_receipts_notified_on'] ?? null));
    }

    /**
     * @return array<string, mixed>
     */
    private function scheduleRow(DuesSchedule $schedule): array
    {
        $rates = [];
        foreach ($schedule->getRates() as $rate) {
            $rates[] = [
                'membership_type_ref' => $rate->getMembershipType()->getId(),
                'age_from' => $rate->getAgeFrom(),
                'age_to' => $rate->getAgeTo(),
                'amount' => $rate->getAmount(),
                'position' => $rate->getPosition(),
            ];
        }

        return [
            'ref' => $schedule->getId(),
            'label' => $schedule->getLabel(),
            'valid_from' => $schedule->getValidFrom()->format('Y-m-d'),
            'period' => $schedule->getPeriod()->value,
            'pro_rata' => $schedule->getProRata()->value,
            'age_reference' => $schedule->getAgeReference()->value,
            'admission_fee' => $schedule->getAdmissionFee(),
            'resolution_number' => $schedule->getResolution()?->registerNumber(),
            'rates' => $rates,
            'created_at' => $schedule->getCreatedAt()->format(DateTimeInterface::ATOM),
        ];
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function importSchedule(array $row, Organization $organization, ImportContext $context): void
    {
        $ref = $row['ref'] ?? null;
        $validFrom = $this->date($row['valid_from'] ?? null);
        $period = BillingPeriod::tryFrom((string) ($row['period'] ?? ''));
        if (!is_int($ref) && !is_string($ref) || $validFrom === null || $period === null) {
            $context->count(self::KIND_SCHEDULES, Outcome::Dropped);

            return;
        }
        $existing = $organization->getId() === null ? null : $this->schedules->findOneBy(['organization' => $organization, 'validFrom' => $validFrom]);
        if ($existing instanceof DuesSchedule) {
            $context->mapRef(DuesSchedule::class, $ref, $existing);
            $context->count(self::KIND_SCHEDULES, Outcome::Matched);

            return;
        }

        $schedule = new DuesSchedule($organization, $validFrom, $this->timestamp($row['created_at'] ?? null));
        $schedule->setLabel((string) ($row['label'] ?? $validFrom->format('Y')));
        $schedule->setPeriod($period);
        $schedule->setProRata(ProRata::tryFrom((string) ($row['pro_rata'] ?? '')) ?? ProRata::None);
        $schedule->setAgeReference(AgeReference::tryFrom((string) ($row['age_reference'] ?? '')) ?? AgeReference::PeriodStart);
        $schedule->setAdmissionFee((int) ($row['admission_fee'] ?? 0));
        $schedule->setResolution($this->resolution($organization, $row['resolution_number'] ?? null));
        foreach (is_array($row['rates'] ?? null) ? $row['rates'] : [] as $rateRow) {
            $type = is_array($rateRow) ? $context->resolveRef(MembershipType::class, $rateRow['membership_type_ref'] ?? null) : null;
            if (!$type instanceof MembershipType || !is_array($rateRow)) {
                continue;
            }
            $rate = new DuesRate($schedule, $type);
            $rate->setAgeFrom(is_int($rateRow['age_from'] ?? null) ? $rateRow['age_from'] : null);
            $rate->setAgeTo(is_int($rateRow['age_to'] ?? null) ? $rateRow['age_to'] : null);
            $rate->setAmount((int) ($rateRow['amount'] ?? 0));
            $rate->setPosition((int) ($rateRow['position'] ?? 0));
            $schedule->addRate($rate);
        }
        $this->em->persist($schedule);
        $context->mapRef(DuesSchedule::class, $ref, $schedule);
        $context->count(self::KIND_SCHEDULES, Outcome::Created);
    }

    private function resolution(Organization $organization, mixed $number): ?Resolution
    {
        if (!is_string($number) || $number === '' || $organization->getId() === null) {
            return null;
        }
        foreach ($this->resolutions->findRegister($organization, null, null, null) as $resolution) {
            if ($resolution->registerNumber() === $number) {
                return $resolution;
            }
        }

        return null;
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function importRun(array $row, ImportContext $context): void
    {
        $ref = $row['ref'] ?? null;
        $schedule = $context->resolveRef(DuesSchedule::class, $row['schedule_ref'] ?? null);
        $start = $this->date($row['period_start'] ?? null);
        $end = $this->date($row['period_end'] ?? null);
        $dueOn = $this->date($row['due_on'] ?? null);
        if (!is_int($ref) && !is_string($ref) || !$schedule instanceof DuesSchedule || $start === null || $end === null || $dueOn === null) {
            $context->count(self::KIND_RUNS, Outcome::Dropped);

            return;
        }
        $existing = $schedule->getId() === null ? null : $this->runs->findOneForPeriod($schedule, $start);
        if ($existing instanceof DuesRun) {
            $context->mapRef(DuesRun::class, $ref, $existing);
            $context->count(self::KIND_RUNS, Outcome::Matched);

            return;
        }

        $run = new DuesRun($schedule, $start, $end, $dueOn, $this->timestamp($row['created_at'] ?? null));
        foreach (is_array($row['exclusions'] ?? null) ? $row['exclusions'] : [] as $number => $reason) {
            $run->exclude((int) $number, (string) $reason);
        }
        $issuedAt = $row['issued_at'] ?? null;
        if (is_string($issuedAt) && $issuedAt !== '') {
            $run->markIssued($this->timestamp($issuedAt), (string) ($row['issued_by'] ?? ''));
        }
        $this->em->persist($run);
        $context->mapRef(DuesRun::class, $ref, $run);
        $context->count(self::KIND_RUNS, Outcome::Created);
    }

    /**
     * @return list<array{office_ref: ?int, finance_access: string}>
     */
    private function officeAccess(Organization $organization): array
    {
        $rows = [];
        foreach ($this->offices->findForOrganization($organization) as $office) {
            if ($office->getFinanceAccess() !== OfficeAccess::None) {
                $rows[] = ['office_ref' => $office->getId(), 'finance_access' => $office->getFinanceAccess()->value];
            }
        }

        return $rows;
    }

    /**
     * @param list<array<array-key, mixed>> $rows
     */
    private function applyOfficeAccess(array $rows, ImportContext $context): void
    {
        foreach ($rows as $row) {
            $office = $context->resolveRef(Office::class, $row['office_ref'] ?? null);
            $access = OfficeAccess::tryFrom((string) ($row['finance_access'] ?? ''));
            if ($office instanceof Office && $access !== null) {
                $office->setFinanceAccess($access);
            }
        }
    }

    /**
     * @return list<array{member_ref: ?int, birth_date: ?string}>
     */
    private function birthDates(Organization $organization): array
    {
        $rows = [];
        foreach ($this->members->findWithBirthDate($organization) as $member) {
            $rows[] = ['member_ref' => $member->getId(), 'birth_date' => $this->cipher->birthDateOf($member)?->format('Y-m-d')];
        }

        return $rows;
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
