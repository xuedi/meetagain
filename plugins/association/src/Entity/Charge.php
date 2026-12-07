<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\ChargeRepository;
use SortDirection;

#[ORM\Entity(repositoryClass: ChargeRepository::class)]
#[ORM\Table(name: 'plg_association_charge')]
#[ORM\UniqueConstraint(name: 'uniq_association_charge_reference', columns: ['organization_id', 'reference'])]
class Charge
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Organization $organization;

    #[ORM\ManyToOne(targetEntity: Member::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Member $member;

    #[ORM\ManyToOne(targetEntity: Member::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Member $payer;

    #[ORM\ManyToOne(targetEntity: DuesRun::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?DuesRun $run = null;

    #[ORM\Column(length: 16, enumType: ChargeKind::class)]
    private ChargeKind $kind;

    #[ORM\Column(length: 35)]
    private string $reference;

    #[ORM\Column(length: 140)]
    private string $description;

    #[ORM\Column]
    private int $amount;

    #[ORM\Column(length: 3)]
    private string $currency;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $periodStart = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $periodEnd = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private DateTimeImmutable $dueOn;

    #[ORM\Column(length: 16, enumType: PaymentMethod::class)]
    private PaymentMethod $method;

    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Charge $corrects = null;

    #[ORM\Column(length: 191, nullable: true)]
    private ?string $note = null;

    /**
     * @var Collection<int, Allocation>
     */
    #[ORM\OneToMany(targetEntity: Allocation::class, mappedBy: 'charge')]
    #[ORM\OrderBy(['bookedOn' => SortDirection::Ascending, 'id' => SortDirection::Ascending])]
    private Collection $allocations;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    public function __construct(
        Member $member,
        Member $payer,
        ChargeKind $kind,
        string $reference,
        string $description,
        int $amount,
        DateTimeImmutable $dueOn,
        PaymentMethod $method,
        DateTimeImmutable $createdAt,
    ) {
        $this->organization = $member->getOrganization();
        $this->member = $member;
        $this->payer = $payer;
        $this->kind = $kind;
        $this->reference = $reference;
        $this->description = $description;
        $this->amount = $amount;
        $this->currency = $member->getOrganization()->getCurrency();
        $this->dueOn = $dueOn->setTime(0, 0);
        $this->method = $method;
        $this->createdAt = $createdAt;
        $this->allocations = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOrganization(): Organization
    {
        return $this->organization;
    }

    public function getMember(): Member
    {
        return $this->member;
    }

    public function getPayer(): Member
    {
        return $this->payer;
    }

    public function getRun(): ?DuesRun
    {
        return $this->run;
    }

    public function setRun(?DuesRun $run): void
    {
        $this->run = $run;
    }

    public function getKind(): ChargeKind
    {
        return $this->kind;
    }

    public function isCredit(): bool
    {
        return $this->kind === ChargeKind::Credit;
    }

    public function getReference(): string
    {
        return $this->reference;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function restoreCurrency(string $currency): void
    {
        $this->currency = $currency;
    }

    public function getPeriodStart(): ?DateTimeImmutable
    {
        return $this->periodStart;
    }

    public function getPeriodEnd(): ?DateTimeImmutable
    {
        return $this->periodEnd;
    }

    public function setPeriod(?DateTimeImmutable $start, ?DateTimeImmutable $end): void
    {
        $this->periodStart = $start?->setTime(0, 0);
        $this->periodEnd = $end?->setTime(0, 0);
    }

    public function getDueOn(): DateTimeImmutable
    {
        return $this->dueOn;
    }

    public function getMethod(): PaymentMethod
    {
        return $this->method;
    }

    public function getCorrects(): ?Charge
    {
        return $this->corrects;
    }

    public function setCorrects(?Charge $corrects): void
    {
        $this->corrects = $corrects;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): void
    {
        $this->note = $note;
    }

    /**
     * @return list<Allocation>
     */
    public function getAllocations(): array
    {
        return array_values($this->allocations->toArray());
    }

    public function addAllocation(Allocation $allocation): void
    {
        if (!$this->allocations->contains($allocation)) {
            $this->allocations->add($allocation);
        }
    }

    public function removeAllocation(Allocation $allocation): void
    {
        $this->allocations->removeElement($allocation);
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
