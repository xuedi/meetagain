<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use App\Entity\User;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\RegisterImportRepository;

#[ORM\Entity(repositoryClass: RegisterImportRepository::class)]
#[ORM\Table(name: 'plg_association_register_import')]
#[ORM\Index(name: 'idx_association_register_import_at', columns: ['organization_id', 'imported_at'])]
class RegisterImport
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Organization $organization;

    #[ORM\Column]
    private DateTimeImmutable $importedAt;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $importer;

    #[ORM\Column(length: 191)]
    private string $importerName;

    #[ORM\Column(length: 32)]
    private string $profile;

    #[ORM\Column(length: 191)]
    private string $fileName;

    #[ORM\Column(length: 64)]
    private string $checksum;

    #[ORM\Column]
    private int $createdCount = 0;

    #[ORM\Column]
    private int $skippedCount = 0;

    #[ORM\Column]
    private int $pseudonymisedCount = 0;

    /**
     * @var list<int>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $createdTypeIds = [];

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $undoneAt = null;

    public function __construct(
        Organization $organization,
        DateTimeImmutable $importedAt,
        ?User $importer,
        string $importerName,
        string $profile,
        string $fileName,
        string $checksum,
    ) {
        $this->organization = $organization;
        $this->importedAt = $importedAt;
        $this->importer = $importer;
        $this->importerName = $importerName;
        $this->profile = $profile;
        $this->fileName = $fileName;
        $this->checksum = $checksum;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOrganization(): Organization
    {
        return $this->organization;
    }

    public function getImportedAt(): DateTimeImmutable
    {
        return $this->importedAt;
    }

    public function getImporter(): ?User
    {
        return $this->importer;
    }

    public function getImporterName(): string
    {
        return $this->importerName;
    }

    public function setImporterName(string $importerName): void
    {
        $this->importerName = $importerName;
    }

    public function getProfile(): string
    {
        return $this->profile;
    }

    public function getFileName(): string
    {
        return $this->fileName;
    }

    public function setFileName(string $fileName): void
    {
        $this->fileName = $fileName;
    }

    public function getChecksum(): string
    {
        return $this->checksum;
    }

    public function getCreatedCount(): int
    {
        return $this->createdCount;
    }

    public function getSkippedCount(): int
    {
        return $this->skippedCount;
    }

    public function getPseudonymisedCount(): int
    {
        return $this->pseudonymisedCount;
    }

    /**
     * @return list<int>
     */
    public function getCreatedTypeIds(): array
    {
        return $this->createdTypeIds;
    }

    /**
     * @param list<int> $createdTypeIds
     */
    public function recordCounts(int $created, int $skipped, int $pseudonymised, array $createdTypeIds): void
    {
        $this->createdCount = $created;
        $this->skippedCount = $skipped;
        $this->pseudonymisedCount = $pseudonymised;
        $this->createdTypeIds = $createdTypeIds;
    }

    public function getUndoneAt(): ?DateTimeImmutable
    {
        return $this->undoneAt;
    }

    public function markUndone(DateTimeImmutable $undoneAt): void
    {
        $this->undoneAt = $undoneAt;
    }
}
