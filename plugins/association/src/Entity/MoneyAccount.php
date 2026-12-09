<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use App\Entity\Event;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\MoneyAccountRepository;

#[ORM\Entity(repositoryClass: MoneyAccountRepository::class)]
#[ORM\Table(name: 'plg_association_money_account')]
class MoneyAccount
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Organization $organization;

    #[ORM\Column(length: 16, enumType: MoneyAccountKind::class)]
    private MoneyAccountKind $kind;

    #[ORM\Column(length: 191)]
    private string $name;

    #[ORM\Column(length: 34, nullable: true)]
    private ?string $iban = null;

    #[ORM\ManyToOne(targetEntity: Event::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Event $event = null;

    #[ORM\Column(length: 16, nullable: true)]
    private ?string $exportAccount = null;

    #[ORM\Column(options: ['default' => 0])]
    private int $openingBalance = 0;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private DateTimeImmutable $openingOn;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $closedOn = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $archived = false;

    #[ORM\Column(options: ['default' => 0])]
    private int $position = 0;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    public function __construct(Organization $organization, MoneyAccountKind $kind, string $name, DateTimeImmutable $openingOn, DateTimeImmutable $createdAt)
    {
        $this->organization = $organization;
        $this->kind = $kind;
        $this->name = $name;
        $this->openingOn = $openingOn->setTime(0, 0);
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

    public function getKind(): MoneyAccountKind
    {
        return $this->kind;
    }

    public function isBank(): bool
    {
        return $this->kind === MoneyAccountKind::Bank;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getIban(): ?string
    {
        return $this->iban;
    }

    public function setIban(?string $iban): void
    {
        $this->iban = $iban;
    }

    public function getEvent(): ?Event
    {
        return $this->event;
    }

    public function setEvent(?Event $event): void
    {
        $this->event = $event;
    }

    public function isEventBox(): bool
    {
        return $this->kind === MoneyAccountKind::Cash && $this->event !== null;
    }

    public function getExportAccount(): ?string
    {
        return $this->exportAccount;
    }

    public function setExportAccount(?string $exportAccount): void
    {
        $this->exportAccount = $exportAccount === null || trim($exportAccount) === '' ? null : trim($exportAccount);
    }

    public function getOpeningBalance(): int
    {
        return $this->openingBalance;
    }

    public function setOpeningBalance(int $openingBalance): void
    {
        $this->openingBalance = $openingBalance;
    }

    public function getOpeningOn(): DateTimeImmutable
    {
        return $this->openingOn;
    }

    public function setOpeningOn(DateTimeImmutable $openingOn): void
    {
        $this->openingOn = $openingOn->setTime(0, 0);
    }

    public function getClosedOn(): ?DateTimeImmutable
    {
        return $this->closedOn;
    }

    public function setClosedOn(?DateTimeImmutable $closedOn): void
    {
        $this->closedOn = $closedOn?->setTime(0, 0);
    }

    public function isOpen(): bool
    {
        return $this->closedOn === null && !$this->archived;
    }

    public function isArchived(): bool
    {
        return $this->archived;
    }

    public function setArchived(bool $archived): void
    {
        $this->archived = $archived;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): void
    {
        $this->position = $position;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
