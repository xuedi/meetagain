<?php declare(strict_types=1);

namespace Plugin\Association\Portability;

use App\Portability\ImportContext;
use App\Portability\Outcome;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Entity\Allowance;
use Plugin\Association\Entity\AllowanceDeclaration;
use Plugin\Association\Entity\Assembly;
use Plugin\Association\Entity\AuditConfirmation;
use Plugin\Association\Entity\Booking;
use Plugin\Association\Entity\BooksExport;
use Plugin\Association\Entity\Contact;
use Plugin\Association\Entity\HoldReason;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\Report;
use Plugin\Association\Entity\ReportKind;
use Plugin\Association\Entity\Reserve;
use Plugin\Association\Entity\ReserveMovement;
use Plugin\Association\Entity\Resolution;
use Plugin\Association\Entity\RetentionHold;
use Plugin\Association\Repository\AllowanceDeclarationRepository;
use Plugin\Association\Repository\AllowanceRepository;
use Plugin\Association\Repository\AuditConfirmationRepository;
use Plugin\Association\Repository\BooksExportRepository;
use Plugin\Association\Repository\ReportRepository;
use Plugin\Association\Repository\ReserveMovementRepository;
use Plugin\Association\Repository\ReserveRepository;
use Plugin\Association\Repository\ResolutionRepository;
use Plugin\Association\Repository\RetentionHoldRepository;

readonly class TreasurerRecords
{
    public const string KIND_REPORTS = 'association_reports';
    public const string KIND_RESERVES = 'association_reserves';
    public const string KIND_ALLOWANCES = 'association_allowances';

    private const string DATE = '!Y-m-d';

    public function __construct(
        private ReportRepository $reports,
        private AuditConfirmationRepository $confirmations,
        private ReserveRepository $reserves,
        private ReserveMovementRepository $movements,
        private RetentionHoldRepository $holds,
        private BooksExportRepository $exports,
        private ResolutionRepository $resolutions,
        private AllowanceRepository $allowances,
        private AllowanceDeclarationRepository $declarations,
        private EntityManagerInterface $em,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function export(Organization $organization): array
    {
        return [
            'allowances' => array_map(static fn(Allowance $allowance): array => [
                'member_ref' => $allowance->getMember()?->getId(),
                'contact_ref' => $allowance->getContact()?->getId(),
                'kind' => $allowance->getKind(),
                'activity' => $allowance->getActivity(),
                'amount' => $allowance->getAmount(),
                'paid_on' => $allowance->getPaidOn()->format('Y-m-d'),
                'booking' => $allowance->getBooking()?->getVoucherNumber(),
                'created_by' => $allowance->getCreatedBy(),
                'created_at' => $allowance->getCreatedAt()->format(DateTimeInterface::ATOM),
            ], $this->allowances->findForOrganization($organization)),
            'allowance_declarations' => array_map(static fn(AllowanceDeclaration $declaration): array => [
                'member_ref' => $declaration->getMember()?->getId(),
                'contact_ref' => $declaration->getContact()?->getId(),
                'kind' => $declaration->getKind(),
                'year' => $declaration->getYear(),
                'elsewhere' => $declaration->getElsewhere(),
                'requested_on' => $declaration->getRequestedOn()?->format('Y-m-d'),
                'signed_on' => $declaration->getSignedOn()?->format('Y-m-d'),
                'online' => $declaration->isOnline(),
                'body' => $declaration->getBody(),
                'checksum' => $declaration->getChecksum(),
                'recorded_by' => $declaration->getRecordedBy(),
                'created_at' => $declaration->getCreatedAt()->format(DateTimeInterface::ATOM),
            ], $this->declarations->findForOrganization($organization)),
            'reports' => array_map(fn(Report $report): array => [
                'kind' => $report->getKind()->value,
                'range_start' => $report->getRangeStart()->format('Y-m-d'),
                'range_end' => $report->getRangeEnd()->format('Y-m-d'),
                'body' => $report->getBody(),
                'checksum' => $report->getChecksum(),
                'bylaws_version' => $report->getBylawsVersion(),
                'rulebook_version' => $report->getRulebookVersion(),
                'issued_by' => $report->getIssuedBy(),
                'issued_at' => $report->getIssuedAt()?->format(DateTimeInterface::ATOM),
                'assembly_ref' => $report->getAssembly()?->getId(),
                'audited_on' => $report->getAuditedOn()?->format('Y-m-d'),
                'scope' => $report->getScope(),
                'findings' => $report->getFindings(),
                'objections' => $report->hasObjections(),
                'recommends_discharge' => $report->getRecommendsDischarge(),
                'drafted_by' => $report->getDraftedBy(),
                'created_at' => $report->getCreatedAt()->format(DateTimeInterface::ATOM),
                'confirmations' => $this->confirmationRows($report),
            ], $this->reports->findForOrganization($organization)),
            'reserves' => array_map(fn(Reserve $reserve): array => [
                'kind' => $reserve->getKind(),
                'name' => $reserve->getName(),
                'purpose' => $reserve->getPurpose(),
                'created_at' => $reserve->getCreatedAt()->format(DateTimeInterface::ATOM),
                'movements' => $this->movementRows($reserve),
            ], $this->reserves->findForOrganization($organization)),
            'retention_holds' => array_map(static fn(RetentionHold $hold): array => [
                'year' => $hold->getYear(),
                'reason' => $hold->getReason()->value,
                'note' => $hold->getNote(),
                'created_by' => $hold->getCreatedBy(),
                'created_at' => $hold->getCreatedAt()->format(DateTimeInterface::ATOM),
            ], $this->holds->findForOrganization($organization)),
            'books_exports' => array_map(static fn(BooksExport $export): array => [
                'exporter' => $export->getExporter(),
                'range_start' => $export->getRangeStart()->format('Y-m-d'),
                'range_end' => $export->getRangeEnd()->format('Y-m-d'),
                'fixed' => $export->isFixed(),
                'booking_count' => $export->getBookingCount(),
                'exported_by' => $export->getExportedBy(),
                'exported_at' => $export->getExportedAt()->format(DateTimeInterface::ATOM),
            ], $this->exports->findForOrganization($organization)),
        ];
    }

    /**
     * @param array<array-key, mixed> $rows
     * @param array<string, Booking> $bookings voucher number => booking
     */
    public function import(array $rows, Organization $organization, ImportContext $context, array $bookings): void
    {
        $isNew = $organization->getId() === null;
        $this->importReports($rows, $organization, $context, $isNew);
        $this->importAllowances($rows, $organization, $context, $bookings, $isNew);
        $this->importReserves($rows, $organization, $context, $isNew);
        $this->importLogs($rows, $organization, $isNew);
    }

    /**
     * @param array<array-key, mixed> $rows
     */
    private function importReports(array $rows, Organization $organization, ImportContext $context, bool $isNew): void
    {
        if (!$isNew && $this->reports->findForOrganization($organization) !== []) {
            return;
        }
        foreach ($this->rowsOf($rows, 'reports') as $row) {
            $kind = ReportKind::tryFrom((string) ($row['kind'] ?? ''));
            $start = $this->date($row['range_start'] ?? null);
            $end = $this->date($row['range_end'] ?? null);
            $body = $this->text($row['body'] ?? null);
            $isBroken = $kind === null || $start === null || $end === null || $body !== null && hash('sha256', $body) !== ($row['checksum'] ?? null);
            if ($isBroken) {
                $context->count(self::KIND_REPORTS, Outcome::Dropped);
                continue;
            }
            $report = new Report($organization, $kind, $start, $end, (string) ($row['drafted_by'] ?? ''), $this->timestamp($row['created_at'] ?? null));
            if ($body !== null) {
                $report->freeze(
                    $body,
                    hash('sha256', $body),
                    $this->text($row['bylaws_version'] ?? null),
                    (string) ($row['rulebook_version'] ?? ''),
                    (string) ($row['issued_by'] ?? ''),
                    $this->timestamp($row['issued_at'] ?? null),
                );
            }
            $assembly = $context->resolveRef(Assembly::class, $row['assembly_ref'] ?? null);
            $report->setAssembly($assembly instanceof Assembly ? $assembly : null);
            $report->setAuditedOn($this->date($row['audited_on'] ?? null));
            $report->setScope($this->text($row['scope'] ?? null));
            $report->setFindings($this->text($row['findings'] ?? null));
            $report->setObjections((bool) ($row['objections'] ?? false));
            $discharge = $row['recommends_discharge'] ?? null;
            $report->setRecommendsDischarge(is_bool($discharge) ? $discharge : null);
            $this->em->persist($report);
            foreach (is_array($row['confirmations'] ?? null) ? $row['confirmations'] : [] as $confirmation) {
                $member = is_array($confirmation) ? $context->resolveRef(Member::class, $confirmation['member_ref'] ?? null) : null;
                $confirmedOn = is_array($confirmation) ? $this->date($confirmation['confirmed_on'] ?? null) : null;
                if ($member instanceof Member && $confirmedOn !== null && is_array($confirmation)) {
                    $this->em->persist(
                        new AuditConfirmation(
                            $report,
                            $member,
                            $confirmedOn,
                            (bool) ($confirmation['online'] ?? false),
                            (string) ($confirmation['recorded_by'] ?? ''),
                            new DateTimeImmutable(),
                        ),
                    );
                }
            }
            $context->count(self::KIND_REPORTS, Outcome::Created);
        }
    }

    /**
     * @param array<array-key, mixed> $rows
     */
    private function importReserves(array $rows, Organization $organization, ImportContext $context, bool $isNew): void
    {
        if (!$isNew && $this->reserves->findForOrganization($organization) !== []) {
            return;
        }
        $resolutions = [];
        foreach ($isNew ? [] : $this->resolutions->findRegister($organization, null, null, null) as $resolution) {
            $resolutions[(string) $resolution->registerNumber()] = $resolution;
        }
        foreach ($this->rowsOf($rows, 'reserves') as $row) {
            $name = (string) ($row['name'] ?? '');
            if ($name === '') {
                $context->count(self::KIND_RESERVES, Outcome::Dropped);
                continue;
            }
            $reserve = new Reserve($organization, (string) ($row['kind'] ?? ''), $name, $this->timestamp($row['created_at'] ?? null));
            $reserve->setPurpose($this->text($row['purpose'] ?? null));
            $this->em->persist($reserve);
            foreach (is_array($row['movements'] ?? null) ? $row['movements'] : [] as $movement) {
                $start = is_array($movement) ? $this->date($movement['fiscal_year_start'] ?? null) : null;
                if ($start === null || !is_array($movement)) {
                    continue;
                }
                $entity = new ReserveMovement(
                    $reserve,
                    $start,
                    (int) ($movement['amount'] ?? 0),
                    (string) ($movement['recorded_by'] ?? ''),
                    $this->timestamp($movement['created_at'] ?? null),
                );
                $resolution = $resolutions[(string) ($movement['resolution_number'] ?? '')] ?? null;
                $entity->setResolution($resolution instanceof Resolution ? $resolution : null);
                $entity->setNote($this->text($movement['note'] ?? null));
                $this->em->persist($entity);
            }
            $context->count(self::KIND_RESERVES, Outcome::Created);
        }
    }

    /**
     * @param array<array-key, mixed> $rows
     */
    private function importLogs(array $rows, Organization $organization, bool $isNew): void
    {
        if (!$isNew) {
            return;
        }
        foreach ($this->rowsOf($rows, 'retention_holds') as $row) {
            $reason = HoldReason::tryFrom((string) ($row['reason'] ?? ''));
            if ($reason !== null) {
                $this->em->persist(
                    new RetentionHold(
                        $organization,
                        (int) ($row['year'] ?? 0),
                        $reason,
                        $this->text($row['note'] ?? null),
                        (string) ($row['created_by'] ?? ''),
                        $this->timestamp($row['created_at'] ?? null),
                    ),
                );
            }
        }
        foreach ($this->rowsOf($rows, 'books_exports') as $row) {
            $start = $this->date($row['range_start'] ?? null);
            $end = $this->date($row['range_end'] ?? null);
            if ($start !== null && $end !== null) {
                $this->em->persist(
                    new BooksExport(
                        $organization,
                        (string) ($row['exporter'] ?? ''),
                        $start,
                        $end,
                        (bool) ($row['fixed'] ?? false),
                        (int) ($row['booking_count'] ?? 0),
                        (string) ($row['exported_by'] ?? ''),
                        $this->timestamp($row['exported_at'] ?? null),
                    ),
                );
            }
        }
    }

    /**
     * @param array<array-key, mixed> $rows
     * @param array<string, Booking> $bookings
     */
    private function importAllowances(array $rows, Organization $organization, ImportContext $context, array $bookings, bool $isNew): void
    {
        if (!$isNew && $this->allowances->findForOrganization($organization) !== []) {
            return;
        }
        foreach ($this->rowsOf($rows, 'allowances') as $row) {
            [$member, $contact] = $this->recipient($row, $context);
            $paidOn = $this->date($row['paid_on'] ?? null);
            if ($member === null && $contact === null || $paidOn === null) {
                $context->count(self::KIND_ALLOWANCES, Outcome::Dropped);
                continue;
            }
            $allowance = new Allowance(
                $organization,
                $member,
                $contact,
                (string) ($row['kind'] ?? ''),
                (string) ($row['activity'] ?? ''),
                (int) ($row['amount'] ?? 0),
                $paidOn,
                (string) ($row['created_by'] ?? ''),
                $this->timestamp($row['created_at'] ?? null),
            );
            $allowance->setBooking($bookings[(string) ($row['booking'] ?? '')] ?? null);
            $this->em->persist($allowance);
            $context->count(self::KIND_ALLOWANCES, Outcome::Created);
        }
        foreach ($this->rowsOf($rows, 'allowance_declarations') as $row) {
            [$member, $contact] = $this->recipient($row, $context);
            $body = $this->text($row['body'] ?? null);
            $isBroken = $member === null && $contact === null || $body !== null && hash('sha256', $body) !== ($row['checksum'] ?? null);
            if ($isBroken) {
                $context->count(self::KIND_ALLOWANCES, Outcome::Dropped);
                continue;
            }
            $declaration = new AllowanceDeclaration(
                $organization,
                $member,
                $contact,
                (string) ($row['kind'] ?? ''),
                (int) ($row['year'] ?? 0),
                $this->timestamp($row['created_at'] ?? null),
            );
            $declaration->setElsewhere((int) ($row['elsewhere'] ?? 0));
            $declaration->setRequestedOn($this->date($row['requested_on'] ?? null));
            $signedOn = $this->date($row['signed_on'] ?? null);
            if ($signedOn !== null && $body !== null) {
                $declaration->sign($signedOn, (bool) ($row['online'] ?? false), $body, hash('sha256', $body), (string) ($row['recorded_by'] ?? ''));
            }
            $this->em->persist($declaration);
            $context->count(self::KIND_ALLOWANCES, Outcome::Created);
        }
    }

    /**
     * @param array<array-key, mixed> $row
     * @return array{0: ?Member, 1: ?Contact}
     */
    private function recipient(array $row, ImportContext $context): array
    {
        $member = $context->resolveRef(Member::class, $row['member_ref'] ?? null);
        $contact = $context->resolveRef(Contact::class, $row['contact_ref'] ?? null);

        return [$member instanceof Member ? $member : null, $member instanceof Member ? null : ($contact instanceof Contact ? $contact : null)];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function confirmationRows(Report $report): array
    {
        $rows = [];
        foreach ($this->confirmations->findForReport($report) as $confirmation) {
            $rows[] = [
                'member_ref' => $confirmation->getMember()->getId(),
                'confirmed_on' => $confirmation->getConfirmedOn()->format('Y-m-d'),
                'online' => $confirmation->isOnline(),
                'recorded_by' => $confirmation->getRecordedBy(),
            ];
        }

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function movementRows(Reserve $reserve): array
    {
        $rows = [];
        foreach ($this->movements->findForReserve($reserve) as $movement) {
            $rows[] = [
                'fiscal_year_start' => $movement->getFiscalYearStart()->format('Y-m-d'),
                'amount' => $movement->getAmount(),
                'resolution_number' => $movement->getResolution()?->registerNumber(),
                'note' => $movement->getNote(),
                'recorded_by' => $movement->getRecordedBy(),
                'created_at' => $movement->getCreatedAt()->format(DateTimeInterface::ATOM),
            ];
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
