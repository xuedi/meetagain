<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\BookingRepository;

#[ORM\Entity(repositoryClass: BookingRepository::class)]
#[ORM\Table(name: 'plg_association_booking')]
#[ORM\UniqueConstraint(name: 'uniq_association_booking_voucher', columns: ['organization_id', 'voucher_year', 'voucher_sequence'])]
#[ORM\Index(name: 'idx_association_booking_booked_on', columns: ['organization_id', 'booked_on'])]
class Booking
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Organization $organization;

    #[ORM\ManyToOne(targetEntity: MoneyAccount::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private MoneyAccount $account;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private DateTimeImmutable $bookedOn;

    #[ORM\Column]
    private int $amount;

    #[ORM\Column(length: 3)]
    private string $currency;

    #[ORM\ManyToOne(targetEntity: Category::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?Category $category = null;

    #[ORM\Column(length: 32, nullable: true)]
    private ?string $sphere = null;

    #[ORM\Column(length: 191)]
    private string $text = '';

    #[ORM\Column(length: 140, nullable: true)]
    private ?string $counterparty = null;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $voucherYear;

    #[ORM\Column]
    private int $voucherSequence;

    #[ORM\ManyToOne(targetEntity: BankEntry::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?BankEntry $entry = null;

    #[ORM\ManyToOne(targetEntity: Allocation::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Allocation $allocation = null;

    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Booking $transfer = null;

    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Booking $reverses = null;

    #[ORM\Column(length: 191)]
    private string $createdBy;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        Organization $organization,
        MoneyAccount $account,
        DateTimeImmutable $bookedOn,
        int $amount,
        int $voucherYear,
        int $voucherSequence,
        string $createdBy,
        DateTimeImmutable $createdAt,
    ) {
        $this->organization = $organization;
        $this->account = $account;
        $this->bookedOn = $bookedOn->setTime(0, 0);
        $this->amount = $amount;
        $this->currency = $organization->getCurrency();
        $this->voucherYear = $voucherYear;
        $this->voucherSequence = $voucherSequence;
        $this->createdBy = $createdBy;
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

    public function getAccount(): MoneyAccount
    {
        return $this->account;
    }

    public function getBookedOn(): DateTimeImmutable
    {
        return $this->bookedOn;
    }

    public function setBookedOn(DateTimeImmutable $bookedOn): void
    {
        $this->bookedOn = $bookedOn->setTime(0, 0);
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function setAmount(int $amount): void
    {
        $this->amount = $amount;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getCategory(): ?Category
    {
        return $this->category;
    }

    public function getSphere(): ?string
    {
        return $this->sphere;
    }

    public function classify(?Category $category, ?string $sphere): void
    {
        $this->category = $category;
        $this->sphere = $category === null ? null : $sphere ?? $category->getSphere();
    }

    public function getText(): string
    {
        return $this->text;
    }

    public function setText(string $text): void
    {
        $this->text = mb_substr(trim($text), 0, 191);
    }

    public function getCounterparty(): ?string
    {
        return $this->counterparty;
    }

    public function setCounterparty(?string $counterparty): void
    {
        $this->counterparty = $counterparty === null || trim($counterparty) === '' ? null : mb_substr(trim($counterparty), 0, 140);
    }

    public function getVoucherYear(): int
    {
        return $this->voucherYear;
    }

    public function getVoucherSequence(): int
    {
        return $this->voucherSequence;
    }

    public function getVoucherNumber(): string
    {
        return sprintf('%d-%04d', $this->voucherYear, $this->voucherSequence);
    }

    public function getEntry(): ?BankEntry
    {
        return $this->entry;
    }

    public function setEntry(?BankEntry $entry): void
    {
        $this->entry = $entry;
    }

    public function getAllocation(): ?Allocation
    {
        return $this->allocation;
    }

    public function setAllocation(?Allocation $allocation): void
    {
        $this->allocation = $allocation;
    }

    public function getTransfer(): ?Booking
    {
        return $this->transfer;
    }

    public function setTransfer(?Booking $transfer): void
    {
        $this->transfer = $transfer;
    }

    public function isTransfer(): bool
    {
        return $this->category === null;
    }

    public function getReverses(): ?Booking
    {
        return $this->reverses;
    }

    public function setReverses(?Booking $reverses): void
    {
        $this->reverses = $reverses;
    }

    public function getCreatedBy(): string
    {
        return $this->createdBy;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function touch(DateTimeImmutable $updatedAt): void
    {
        $this->updatedAt = $updatedAt;
    }

    /**
     * @return array{account: int, booked_on: string, amount: int, category: ?int, sphere: ?string, text: string, counterparty: ?string}
     */
    public function snapshot(): array
    {
        return [
            'account' => (int) $this->account->getId(),
            'booked_on' => $this->bookedOn->format('Y-m-d'),
            'amount' => $this->amount,
            'category' => $this->category?->getId(),
            'sphere' => $this->sphere,
            'text' => $this->text,
            'counterparty' => $this->counterparty,
        ];
    }
}
