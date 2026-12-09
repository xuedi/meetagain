<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\AllocationRepository;

#[ORM\Entity(repositoryClass: AllocationRepository::class)]
#[ORM\Table(name: 'plg_association_allocation')]
class Allocation
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Charge::class, inversedBy: 'allocations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Charge $charge;

    #[ORM\Column]
    private int $amount;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private DateTimeImmutable $bookedOn;

    #[ORM\Column(length: 16, enumType: AllocationSource::class)]
    private AllocationSource $source;

    #[ORM\ManyToOne(targetEntity: BankEntry::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?BankEntry $entry = null;

    #[ORM\ManyToOne(targetEntity: Debit::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Debit $debit = null;

    #[ORM\Column(length: 4, nullable: true)]
    private ?string $returnReason = null;

    #[ORM\Column(length: 191, nullable: true)]
    private ?string $note = null;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    public function __construct(Charge $charge, int $amount, DateTimeImmutable $bookedOn, AllocationSource $source, DateTimeImmutable $createdAt)
    {
        $this->charge = $charge;
        $this->amount = $amount;
        $this->bookedOn = $bookedOn->setTime(0, 0);
        $this->source = $source;
        $this->createdAt = $createdAt;
        $charge->addAllocation($this);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCharge(): Charge
    {
        return $this->charge;
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function getBookedOn(): DateTimeImmutable
    {
        return $this->bookedOn;
    }

    public function getSource(): AllocationSource
    {
        return $this->source;
    }

    public function isReturn(): bool
    {
        return $this->amount < 0;
    }

    public function getEntry(): ?BankEntry
    {
        return $this->entry;
    }

    public function setEntry(?BankEntry $entry): void
    {
        $this->entry = $entry;
    }

    public function getDebit(): ?Debit
    {
        return $this->debit;
    }

    public function setDebit(?Debit $debit): void
    {
        $this->debit = $debit;
    }

    public function getReturnReason(): ?string
    {
        return $this->returnReason;
    }

    public function setReturnReason(?string $returnReason): void
    {
        $this->returnReason = $returnReason;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): void
    {
        $this->note = $note;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
