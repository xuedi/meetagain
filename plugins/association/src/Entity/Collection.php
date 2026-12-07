<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection as Rows;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\CollectionRepository;
use SortDirection;

#[ORM\Entity(repositoryClass: CollectionRepository::class)]
#[ORM\Table(name: 'plg_association_collection')]
class Collection
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Organization $organization;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private DateTimeImmutable $dueOn;

    #[ORM\Column(length: 35, nullable: true)]
    private ?string $messageId = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $file = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $checksum = null;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $exportedAt = null;

    #[ORM\Column(length: 191, nullable: true)]
    private ?string $exportedBy = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $bookedOn = null;

    /**
     * @var Rows<int, Debit>
     */
    #[ORM\OneToMany(targetEntity: Debit::class, mappedBy: 'collection', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => SortDirection::Ascending])]
    private Rows $debits;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    public function __construct(Organization $organization, DateTimeImmutable $dueOn, DateTimeImmutable $createdAt)
    {
        $this->organization = $organization;
        $this->dueOn = $dueOn->setTime(0, 0);
        $this->createdAt = $createdAt;
        $this->debits = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOrganization(): Organization
    {
        return $this->organization;
    }

    public function getDueOn(): DateTimeImmutable
    {
        return $this->dueOn;
    }

    public function setDueOn(DateTimeImmutable $dueOn): void
    {
        $this->dueOn = $dueOn->setTime(0, 0);
    }

    public function getMessageId(): ?string
    {
        return $this->messageId;
    }

    public function getFile(): ?string
    {
        return $this->file;
    }

    public function getChecksum(): ?string
    {
        return $this->checksum;
    }

    public function getExportedAt(): ?DateTimeImmutable
    {
        return $this->exportedAt;
    }

    public function getExportedBy(): ?string
    {
        return $this->exportedBy;
    }

    public function isExported(): bool
    {
        return $this->exportedAt !== null;
    }

    public function freeze(string $messageId, string $file, DateTimeImmutable $exportedAt, string $exportedBy): void
    {
        $this->messageId = $messageId;
        $this->file = $file;
        $this->checksum = hash('sha256', $file);
        $this->exportedAt = $exportedAt;
        $this->exportedBy = $exportedBy;
    }

    public function restoreFrozen(string $messageId, string $file, string $checksum, DateTimeImmutable $exportedAt, string $exportedBy): void
    {
        $this->messageId = $messageId;
        $this->file = $file;
        $this->checksum = $checksum;
        $this->exportedAt = $exportedAt;
        $this->exportedBy = $exportedBy;
    }

    public function getBookedOn(): ?DateTimeImmutable
    {
        return $this->bookedOn;
    }

    public function setBookedOn(?DateTimeImmutable $bookedOn): void
    {
        $this->bookedOn = $bookedOn?->setTime(0, 0);
    }

    /**
     * @return list<Debit>
     */
    public function getDebits(): array
    {
        return array_values($this->debits->toArray());
    }

    public function addDebit(Debit $debit): void
    {
        if (!$this->debits->contains($debit)) {
            $this->debits->add($debit);
        }
    }

    public function removeDebit(Debit $debit): void
    {
        $this->debits->removeElement($debit);
    }

    public function total(): int
    {
        $total = 0;
        foreach ($this->debits as $debit) {
            $total += $debit->getAmount();
        }

        return $total;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
