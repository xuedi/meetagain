<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\CashCountRepository;

#[ORM\Entity(repositoryClass: CashCountRepository::class)]
#[ORM\Table(name: 'plg_association_cash_count')]
class CashCount
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: MoneyAccount::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private MoneyAccount $account;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private DateTimeImmutable $countedOn;

    /**
     * @var array<int|string, int> denomination in minor units => pieces
     */
    #[ORM\Column(type: Types::JSON)]
    private array $denominations;

    #[ORM\Column]
    private int $counted;

    #[ORM\Column]
    private int $bookBalance;

    #[ORM\Column(length: 191)]
    private string $countedBy;

    #[ORM\Column(length: 191, nullable: true)]
    private ?string $witness;

    #[ORM\Column(length: 64)]
    private string $checksum = '';

    #[ORM\ManyToOne(targetEntity: Booking::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Booking $difference = null;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    /**
     * @param array<int|string, int> $denominations
     */
    public function __construct(
        MoneyAccount $account,
        DateTimeImmutable $countedOn,
        array $denominations,
        int $counted,
        int $bookBalance,
        string $countedBy,
        ?string $witness,
        DateTimeImmutable $createdAt,
    ) {
        $this->account = $account;
        $this->countedOn = $countedOn->setTime(0, 0);
        $this->denominations = $denominations;
        $this->counted = $counted;
        $this->bookBalance = $bookBalance;
        $this->countedBy = $countedBy;
        $this->witness = $witness;
        $this->createdAt = $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAccount(): MoneyAccount
    {
        return $this->account;
    }

    public function getCountedOn(): DateTimeImmutable
    {
        return $this->countedOn;
    }

    /**
     * @return array<int|string, int>
     */
    public function getDenominations(): array
    {
        return $this->denominations;
    }

    public function getCounted(): int
    {
        return $this->counted;
    }

    public function getBookBalance(): int
    {
        return $this->bookBalance;
    }

    public function getDifferenceAmount(): int
    {
        return $this->counted - $this->bookBalance;
    }

    public function getCountedBy(): string
    {
        return $this->countedBy;
    }

    public function getWitness(): ?string
    {
        return $this->witness;
    }

    public function getChecksum(): string
    {
        return $this->checksum;
    }

    public function seal(string $checksum): void
    {
        $this->checksum = $checksum;
    }

    public function getDifference(): ?Booking
    {
        return $this->difference;
    }

    public function setDifference(?Booking $difference): void
    {
        $this->difference = $difference;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
