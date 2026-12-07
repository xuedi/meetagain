<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection as Rows;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\DebitRepository;

#[ORM\Entity(repositoryClass: DebitRepository::class)]
#[ORM\Table(name: 'plg_association_debit')]
#[ORM\UniqueConstraint(name: 'uniq_association_debit_payer', columns: ['collection_id', 'payer_id'])]
#[ORM\Index(name: 'idx_association_debit_end_to_end', columns: ['end_to_end_id'])]
class Debit
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Collection::class, inversedBy: 'debits')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Collection $collection;

    #[ORM\ManyToOne(targetEntity: Member::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Member $payer;

    #[ORM\ManyToOne(targetEntity: Mandate::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Mandate $mandate;

    #[ORM\Column]
    private int $amount = 0;

    #[ORM\Column(length: 35)]
    private string $endToEndId;

    #[ORM\Column(length: 4, nullable: true, enumType: SequenceType::class)]
    private ?SequenceType $sequence = null;

    /**
     * @var Rows<int, Charge>
     */
    #[ORM\ManyToMany(targetEntity: Charge::class)]
    #[ORM\JoinTable(name: 'plg_association_debit_charge')]
    #[ORM\JoinColumn(name: 'debit_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'charge_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private Rows $charges;

    #[ORM\ManyToOne(targetEntity: Notice::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Notice $notice = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $settledOn = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $returnedOn = null;

    #[ORM\Column(length: 4, nullable: true)]
    private ?string $returnReason = null;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    public function __construct(Collection $collection, Member $payer, Mandate $mandate, string $endToEndId, DateTimeImmutable $createdAt)
    {
        $this->collection = $collection;
        $this->payer = $payer;
        $this->mandate = $mandate;
        $this->endToEndId = $endToEndId;
        $this->createdAt = $createdAt;
        $this->charges = new ArrayCollection();
        $collection->addDebit($this);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCollection(): Collection
    {
        return $this->collection;
    }

    public function getPayer(): Member
    {
        return $this->payer;
    }

    public function getMandate(): Mandate
    {
        return $this->mandate;
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function setAmount(int $amount): void
    {
        $this->amount = $amount;
    }

    public function getEndToEndId(): string
    {
        return $this->endToEndId;
    }

    public function getSequence(): ?SequenceType
    {
        return $this->sequence;
    }

    public function setSequence(?SequenceType $sequence): void
    {
        $this->sequence = $sequence;
    }

    /**
     * @return list<Charge>
     */
    public function getCharges(): array
    {
        return array_values($this->charges->toArray());
    }

    public function addCharge(Charge $charge): void
    {
        if (!$this->charges->contains($charge)) {
            $this->charges->add($charge);
        }
    }

    public function getNotice(): ?Notice
    {
        return $this->notice;
    }

    public function setNotice(?Notice $notice): void
    {
        $this->notice = $notice;
    }

    public function getSettledOn(): ?DateTimeImmutable
    {
        return $this->settledOn;
    }

    public function setSettledOn(?DateTimeImmutable $settledOn): void
    {
        $this->settledOn = $settledOn?->setTime(0, 0);
    }

    public function getReturnedOn(): ?DateTimeImmutable
    {
        return $this->returnedOn;
    }

    public function getReturnReason(): ?string
    {
        return $this->returnReason;
    }

    public function markReturned(DateTimeImmutable $on, string $reason): void
    {
        $this->returnedOn = $on->setTime(0, 0);
        $this->returnReason = $reason;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
