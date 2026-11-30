<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\RegisterExport;
use Plugin\Association\Privacy\ExportPurpose;
use Plugin\Association\Repository\RegisterExportRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

readonly class ExportService
{
    public const string BOM = "\u{FEFF}";
    public const string DELIMITER = ';';
    public const int REASON_MAX_LENGTH = 500;

    private const string FORMULA_START = '/^[=+\-@\t\r]/';

    public function __construct(
        private RegisterExportRepository $exports,
        private RegisterService $register,
        private TranslatorInterface $translator,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {}

    /**
     * @param list<string> $optionalFields
     */
    public function exportList(
        Organization $organization,
        ExportPurpose $purpose,
        ?Member $requester,
        ?string $reason,
        array $optionalFields,
        ?User $actor,
    ): string {
        $fields = [RegisterExport::FIELD_NAME];
        foreach (RegisterExport::OPTIONAL_FIELDS as $field) {
            if (in_array($field, $optionalFields, true)) {
                $fields[] = $field;
            }
        }
        $members = $this->register->current($organization);
        $this->log($organization, $purpose, $requester, $reason, $fields, count($members), $actor);

        return $this->csv($members, $fields);
    }

    public function logAccessCopy(Member $member, ?User $actor): void
    {
        $this->log($member->getOrganization(), ExportPurpose::AccessRequest, $member, null, [RegisterExport::FIELD_ENTRY], 1, $actor);
    }

    /**
     * @param list<Member> $members
     * @param list<string> $fields
     */
    public function csv(array $members, array $fields): string
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            return '';
        }

        fputcsv($handle, $this->header($fields), self::DELIMITER, escape: '');
        $today = $this->register->today();
        foreach ($members as $member) {
            if ($member->isFormer($today) || $member->isPseudonymised()) {
                continue;
            }
            fputcsv($handle, $this->row($member, $fields), self::DELIMITER, escape: '');
        }
        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return self::BOM . $csv;
    }

    /**
     * @return list<RegisterExport>
     */
    public function logOf(Organization $organization): array
    {
        return $this->exports->findForOrganization($organization);
    }

    /**
     * @return list<RegisterExport>
     */
    public function requestsOf(Member $member): array
    {
        return $member->getId() === null ? [] : $this->exports->findRequestedBy($member);
    }

    /**
     * @param list<string> $fields
     */
    private function log(
        Organization $organization,
        ExportPurpose $purpose,
        ?Member $requester,
        ?string $reason,
        array $fields,
        int $rowCount,
        ?User $actor,
    ): void {
        $reason = trim((string) $reason);
        $this->entityManager->persist(
            new RegisterExport(
                $organization,
                $this->clock->now(),
                $actor,
                (string) $actor?->getName(),
                $purpose,
                $requester,
                $reason === '' ? null : mb_substr($reason, 0, self::REASON_MAX_LENGTH),
                $fields,
                $rowCount,
            ),
        );
        $this->entityManager->flush();
    }

    /**
     * @param list<string> $fields
     * @return list<string>
     */
    private function header(array $fields): array
    {
        $columns = [];
        foreach ($this->columns($fields) as $column) {
            $columns[] = $this->translator->trans('association_admin_register.csv_' . $column);
        }

        return $columns;
    }

    /**
     * @param list<string> $fields
     * @return list<string>
     */
    private function row(Member $member, array $fields): array
    {
        $values = [
            'number' => (string) $member->getMemberNumber(),
            'first_name' => $member->getFirstName(),
            'last_name' => $member->getLastName(),
            'street' => (string) $member->getStreet(),
            'postal_code' => (string) $member->getPostalCode(),
            'city' => (string) $member->getCity(),
            'email' => (string) $member->getEmail(),
            'phone' => (string) $member->getPhone(),
        ];
        $row = [];
        foreach ($this->columns($fields) as $column) {
            $row[] = $this->guard($values[$column]);
        }

        return $row;
    }

    private function guard(string $value): string
    {
        return preg_match(self::FORMULA_START, $value) === 1 ? "'" . $value : $value;
    }

    /**
     * @param list<string> $fields
     * @return list<string>
     */
    private function columns(array $fields): array
    {
        $columns = ['number', 'first_name', 'last_name'];
        if (in_array(RegisterExport::FIELD_ADDRESS, $fields, true)) {
            array_push($columns, 'street', 'postal_code', 'city');
        }
        if (in_array(RegisterExport::FIELD_EMAIL, $fields, true)) {
            $columns[] = 'email';
        }
        if (in_array(RegisterExport::FIELD_PHONE, $fields, true)) {
            $columns[] = 'phone';
        }

        return $columns;
    }
}
