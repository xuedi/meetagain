<?php declare(strict_types=1);

namespace Plugin\Association\Portability;

use App\Portability\ImportContext;
use App\Portability\Outcome;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\PrivacyNotice;
use Plugin\Association\Entity\RegisterExport;
use Plugin\Association\Privacy\ExportPurpose;
use Plugin\Association\Repository\PrivacyNoticeRepository;
use Plugin\Association\Repository\RegisterExportRepository;

readonly class PrivacyRecords
{
    public const string KIND_NOTICES = 'association_privacy_notices';
    public const string KIND_EXPORTS = 'association_register_exports';

    public function __construct(
        private PrivacyNoticeRepository $notices,
        private RegisterExportRepository $exports,
        private EntityManagerInterface $em,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function settings(Organization $organization): array
    {
        return [
            'privacy_contact' => $organization->getPrivacyContact(),
            'data_protection_officer' => $organization->getDataProtectionOfficer(),
            'recipients' => $organization->getRecipients(),
            'technical_measures' => $organization->getTechnicalMeasures(),
            'former_retention_years' => $organization->getFormerRetentionYears(),
            'notice_addendum' => $organization->getNoticeAddendum(),
        ];
    }

    /**
     * @param array<array-key, mixed> $row
     */
    public function applySettings(Organization $organization, array $row): void
    {
        $organization->setPrivacyContact($this->text($row['privacy_contact'] ?? null));
        $organization->setDataProtectionOfficer($this->text($row['data_protection_officer'] ?? null));
        $organization->setRecipients($this->text($row['recipients'] ?? null));
        $organization->setTechnicalMeasures($this->text($row['technical_measures'] ?? null));
        $retentionYears = $row['former_retention_years'] ?? null;
        $organization->setFormerRetentionYears(is_int($retentionYears) && $retentionYears >= 0 ? $retentionYears : null);
        $organization->setNoticeAddendum($this->text($row['notice_addendum'] ?? null));
    }

    /**
     * @return array{privacy_notices: list<array<string, mixed>>, register_exports: list<array<string, mixed>>}
     */
    public function export(Organization $organization): array
    {
        return [
            'privacy_notices' => array_map(static fn(PrivacyNotice $notice): array => [
                'version' => $notice->getVersion(),
                'locale' => $notice->getLocale(),
                'body' => $notice->getBody(),
                'published_on' => $notice->getPublishedOn()->format('Y-m-d'),
                'published_by' => $notice->getPublishedBy(),
                'created_at' => $notice->getCreatedAt()->format(DateTimeInterface::ATOM),
            ], array_reverse($this->notices->findForOrganization($organization))),
            'register_exports' => array_map(static fn(RegisterExport $export): array => [
                'exported_at' => $export->getExportedAt()->format(DateTimeInterface::ATOM),
                'exporter_name' => $export->getExporterName(),
                'purpose' => $export->getPurpose()->value,
                'requester_number' => $export->getRequester()?->getMemberNumber(),
                'reason' => $export->getReason(),
                'fields' => $export->getFields(),
                'row_count' => $export->getRowCount(),
            ], array_reverse($this->exports->findForOrganization($organization))),
        ];
    }

    /**
     * @param array<array-key, mixed> $rows
     * @param array<int, Member> $byNumber
     */
    public function import(array $rows, Organization $organization, ImportContext $context, array $byNumber): void
    {
        $versions = [];
        foreach ($organization->getId() === null ? [] : $this->notices->findForOrganization($organization) as $notice) {
            $versions[$notice->getVersion()] = true;
        }
        foreach ($this->rowsOf($rows, 'privacy_notices') as $row) {
            $this->importNotice($row, $organization, $context, $versions);
        }

        $exports = [];
        foreach ($organization->getId() === null ? [] : $this->exports->findForOrganization($organization) as $export) {
            $exports[$this->exportKey($export->getExportedAt(), $export->getPurpose())] = true;
        }
        foreach ($this->rowsOf($rows, 'register_exports') as $row) {
            $this->importExport($row, $organization, $context, $exports, $byNumber);
        }
    }

    /**
     * @param array<array-key, mixed> $row
     * @param array<int, true> $known
     */
    private function importNotice(array $row, Organization $organization, ImportContext $context, array &$known): void
    {
        $version = $row['version'] ?? null;
        $publishedOn = is_string($row['published_on'] ?? null) ? DateTimeImmutable::createFromFormat('!Y-m-d', $row['published_on']) : false;
        $body = (string) ($row['body'] ?? '');
        if (!is_int($version) || $version < 1 || $publishedOn === false || $body === '') {
            $context->count(self::KIND_NOTICES, Outcome::Dropped);

            return;
        }
        if (isset($known[$version])) {
            $context->count(self::KIND_NOTICES, Outcome::Matched);

            return;
        }

        $known[$version] = true;
        $this->em->persist(
            new PrivacyNotice(
                $organization,
                $version,
                (string) ($row['locale'] ?? ''),
                $body,
                $publishedOn,
                (string) ($row['published_by'] ?? ''),
                $this->timestamp($row['created_at'] ?? null) ?: new DateTimeImmutable(),
            ),
        );
        $context->count(self::KIND_NOTICES, Outcome::Created);
    }

    /**
     * @param array<array-key, mixed> $row
     * @param array<string, true> $known
     * @param array<int, Member> $byNumber
     */
    private function importExport(array $row, Organization $organization, ImportContext $context, array &$known, array $byNumber): void
    {
        $exportedAt = $this->timestamp($row['exported_at'] ?? null);
        $purpose = ExportPurpose::tryFrom((string) ($row['purpose'] ?? ''));
        if ($exportedAt === false || $purpose === null) {
            $context->count(self::KIND_EXPORTS, Outcome::Dropped);

            return;
        }

        $key = $this->exportKey($exportedAt, $purpose);
        if (isset($known[$key])) {
            $context->count(self::KIND_EXPORTS, Outcome::Matched);

            return;
        }

        $known[$key] = true;
        $requester = $row['requester_number'] ?? null;
        $fields = is_array($row['fields'] ?? null) ? array_values(array_filter($row['fields'], is_string(...))) : [];
        $this->em->persist(
            new RegisterExport(
                $organization,
                $exportedAt,
                null,
                (string) ($row['exporter_name'] ?? ''),
                $purpose,
                is_int($requester) ? $byNumber[$requester] ?? null : null,
                $this->text($row['reason'] ?? null),
                $fields,
                (int) ($row['row_count'] ?? 0),
            ),
        );
        $context->count(self::KIND_EXPORTS, Outcome::Created);
    }

    private function exportKey(DateTimeImmutable $exportedAt, ExportPurpose $purpose): string
    {
        return $exportedAt->format(DateTimeInterface::ATOM) . '|' . $purpose->value;
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    private function timestamp(mixed $value): DateTimeImmutable|false
    {
        return is_string($value) ? DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, $value) : false;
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
}
