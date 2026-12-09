<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\BankStatementRepository;

#[ORM\Entity(repositoryClass: BankStatementRepository::class)]
#[ORM\Table(name: 'plg_association_bank_statement')]
#[ORM\UniqueConstraint(name: 'uniq_association_bank_statement_checksum', columns: ['organization_id', 'checksum'])]
class BankStatement
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Organization $organization;

    #[ORM\Column(length: 34)]
    private string $account;

    #[ORM\Column(length: 32)]
    private string $format;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $fromOn;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $toOn;

    #[ORM\Column(length: 64)]
    private string $checksum;

    #[ORM\Column(options: ['default' => 0])]
    private int $entryCount = 0;

    #[ORM\Column(options: ['default' => 0])]
    private int $newCount = 0;

    #[ORM\Column(options: ['default' => 0])]
    private int $duplicateCount = 0;

    #[ORM\Column(options: ['default' => 0])]
    private int $refusedCount = 0;

    #[ORM\Column(length: 191)]
    private string $importedBy;

    #[ORM\Column]
    private DateTimeImmutable $importedAt;

    public function __construct(
        Organization $organization,
        string $account,
        string $format,
        ?DateTimeImmutable $fromOn,
        ?DateTimeImmutable $toOn,
        string $checksum,
        string $importedBy,
        DateTimeImmutable $importedAt,
    ) {
        $this->organization = $organization;
        $this->account = $account;
        $this->format = $format;
        $this->fromOn = $fromOn?->setTime(0, 0);
        $this->toOn = $toOn?->setTime(0, 0);
        $this->checksum = $checksum;
        $this->importedBy = $importedBy;
        $this->importedAt = $importedAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOrganization(): Organization
    {
        return $this->organization;
    }

    public function getAccount(): string
    {
        return $this->account;
    }

    public function getFormat(): string
    {
        return $this->format;
    }

    public function getFromOn(): ?DateTimeImmutable
    {
        return $this->fromOn;
    }

    public function getToOn(): ?DateTimeImmutable
    {
        return $this->toOn;
    }

    public function getChecksum(): string
    {
        return $this->checksum;
    }

    public function getEntryCount(): int
    {
        return $this->entryCount;
    }

    public function getNewCount(): int
    {
        return $this->newCount;
    }

    public function getDuplicateCount(): int
    {
        return $this->duplicateCount;
    }

    public function getRefusedCount(): int
    {
        return $this->refusedCount;
    }

    public function recordCounts(int $entries, int $new, int $duplicates, int $refused): void
    {
        $this->entryCount = $entries;
        $this->newCount = $new;
        $this->duplicateCount = $duplicates;
        $this->refusedCount = $refused;
    }

    public function getImportedBy(): string
    {
        return $this->importedBy;
    }

    public function getImportedAt(): DateTimeImmutable
    {
        return $this->importedAt;
    }
}
