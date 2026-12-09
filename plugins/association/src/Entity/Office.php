<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\OfficeRepository;

#[ORM\Entity(repositoryClass: OfficeRepository::class)]
#[ORM\Table(name: 'plg_association_office')]
class Office
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Organization $organization;

    #[ORM\Column(length: 191)]
    private string $name = '';

    #[ORM\Column(options: ['default' => 1])]
    private int $seats = 1;

    #[ORM\Column(options: ['default' => false])]
    private bool $board = false;

    #[ORM\Column(length: 16, enumType: OfficeAccess::class, options: ['default' => 'none'])]
    private OfficeAccess $access = OfficeAccess::None;

    #[ORM\Column(length: 16, enumType: OfficeAccess::class, options: ['default' => 'none'])]
    private OfficeAccess $financeAccess = OfficeAccess::None;

    #[ORM\Column(options: ['default' => false])]
    private bool $audits = false;

    #[ORM\Column(nullable: true)]
    private ?int $termYears = null;

    #[ORM\Column(options: ['default' => 0])]
    private int $position = 0;

    #[ORM\Column(options: ['default' => false])]
    private bool $archived = false;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    public function __construct(Organization $organization, DateTimeImmutable $createdAt)
    {
        $this->organization = $organization;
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

    public function getSeats(): int
    {
        return $this->seats;
    }

    public function setSeats(int $seats): void
    {
        $this->seats = $seats;
    }

    public function isBoard(): bool
    {
        return $this->board;
    }

    public function setBoard(bool $board): void
    {
        $this->board = $board;
    }

    public function getAccess(): OfficeAccess
    {
        return $this->access;
    }

    public function setAccess(OfficeAccess $access): void
    {
        $this->access = $access;
    }

    public function getFinanceAccess(): OfficeAccess
    {
        return $this->financeAccess;
    }

    public function setFinanceAccess(OfficeAccess $financeAccess): void
    {
        $this->financeAccess = $financeAccess;
    }

    public function isAudits(): bool
    {
        return $this->audits;
    }

    public function setAudits(bool $audits): void
    {
        $this->audits = $audits;
    }

    public function getTermYears(): ?int
    {
        return $this->termYears;
    }

    public function setTermYears(?int $termYears): void
    {
        $this->termYears = $termYears;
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
