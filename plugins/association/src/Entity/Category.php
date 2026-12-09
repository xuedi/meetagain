<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\CategoryRepository;

#[ORM\Entity(repositoryClass: CategoryRepository::class)]
#[ORM\Table(name: 'plg_association_category')]
class Category
{
    public const string ROLE_DUES = 'dues';
    public const string ROLE_FEES = 'fees';
    public const string ROLE_DONATIONS = 'donations';
    public const string ROLE_BANK_FEES = 'bank_fees';
    public const string ROLE_CASH_DIFFERENCE = 'cash_difference';
    public const string ALLOWANCE_ROLE = 'allowance:';

    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Organization $organization;

    #[ORM\Column(length: 191)]
    private string $name;

    #[ORM\Column(length: 16, enumType: CategoryDirection::class)]
    private CategoryDirection $direction;

    #[ORM\Column(length: 32)]
    private string $sphere;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $role = null;

    #[ORM\Column(length: 16, nullable: true)]
    private ?string $exportAccount = null;

    #[ORM\Column(options: ['default' => 0])]
    private int $position = 0;

    #[ORM\Column(options: ['default' => false])]
    private bool $archived = false;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    public function __construct(Organization $organization, string $name, CategoryDirection $direction, string $sphere, DateTimeImmutable $createdAt)
    {
        $this->organization = $organization;
        $this->name = $name;
        $this->direction = $direction;
        $this->sphere = $sphere;
        $this->createdAt = $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOrganization(): Organization
    {
        return $this->organization;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getDirection(): CategoryDirection
    {
        return $this->direction;
    }

    public function setDirection(CategoryDirection $direction): void
    {
        $this->direction = $direction;
    }

    public function isIncome(): bool
    {
        return $this->direction === CategoryDirection::Income;
    }

    public function getSphere(): string
    {
        return $this->sphere;
    }

    public function setSphere(string $sphere): void
    {
        $this->sphere = $sphere;
    }

    public function getRole(): ?string
    {
        return $this->role;
    }

    public function setRole(?string $role): void
    {
        $this->role = $role;
    }

    public function getExportAccount(): ?string
    {
        return $this->exportAccount;
    }

    public function setExportAccount(?string $exportAccount): void
    {
        $this->exportAccount = $exportAccount === null || trim($exportAccount) === '' ? null : trim($exportAccount);
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): void
    {
        $this->position = $position;
    }

    public function isArchived(): bool
    {
        return $this->archived;
    }

    public function setArchived(bool $archived): void
    {
        $this->archived = $archived;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
