<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use App\Entity\User;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Privacy\ExportPurpose;
use Plugin\Association\Repository\RegisterExportRepository;

#[ORM\Entity(repositoryClass: RegisterExportRepository::class)]
#[ORM\Table(name: 'plg_association_register_export')]
#[ORM\Index(name: 'idx_association_register_export_at', columns: ['organization_id', 'exported_at'])]
class RegisterExport
{
    public const string FIELD_NAME = 'name';
    public const string FIELD_ADDRESS = 'address';
    public const string FIELD_EMAIL = 'email';
    public const string FIELD_PHONE = 'phone';
    public const string FIELD_ENTRY = 'entry';
    public const array OPTIONAL_FIELDS = [self::FIELD_ADDRESS, self::FIELD_EMAIL, self::FIELD_PHONE];

    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Organization $organization;

    #[ORM\Column]
    private DateTimeImmutable $exportedAt;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $exporter;

    #[ORM\Column(length: 191)]
    private string $exporterName;

    #[ORM\Column(length: 32, enumType: ExportPurpose::class)]
    private ExportPurpose $purpose;

    #[ORM\ManyToOne(targetEntity: Member::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Member $requester;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $reason;

    /**
     * @var list<string>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $fields;

    #[ORM\Column]
    private int $rowCount;

    /**
     * @param list<string> $fields
     */
    public function __construct(
        Organization $organization,
        DateTimeImmutable $exportedAt,
        ?User $exporter,
        string $exporterName,
        ExportPurpose $purpose,
        ?Member $requester,
        ?string $reason,
        array $fields,
        int $rowCount,
    ) {
        $this->organization = $organization;
        $this->exportedAt = $exportedAt;
        $this->exporter = $exporter;
        $this->exporterName = $exporterName;
        $this->purpose = $purpose;
        $this->requester = $requester;
        $this->reason = $reason;
        $this->fields = $fields;
        $this->rowCount = $rowCount;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOrganization(): Organization
    {
        return $this->organization;
    }

    public function getExportedAt(): DateTimeImmutable
    {
        return $this->exportedAt;
    }

    public function getExporter(): ?User
    {
        return $this->exporter;
    }

    public function getExporterName(): string
    {
        return $this->exporterName;
    }

    public function getPurpose(): ExportPurpose
    {
        return $this->purpose;
    }

    public function getRequester(): ?Member
    {
        return $this->requester;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    /**
     * @return list<string>
     */
    public function getFields(): array
    {
        return $this->fields;
    }

    public function getRowCount(): int
    {
        return $this->rowCount;
    }
}
