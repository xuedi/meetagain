<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\DemandRepository;
use SortDirection;

#[ORM\Entity(repositoryClass: DemandRepository::class)]
#[ORM\Table(name: 'plg_association_demand')]
class Demand
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Organization $organization;

    #[ORM\Column(type: Types::TEXT)]
    private string $purpose;

    #[ORM\Column(type: Types::TEXT)]
    private string $reasons;

    #[ORM\ManyToOne(targetEntity: Member::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Member $initiator;

    #[ORM\Column(length: 191)]
    private string $initiatorName;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private DateTimeImmutable $startedOn;

    #[ORM\ManyToOne(targetEntity: Assembly::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Assembly $assembly = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $refusedOn = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $refusalReason = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $withdrawnOn = null;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    /** @var Collection<int, Supporter> */
    #[ORM\OneToMany(targetEntity: Supporter::class, mappedBy: 'demand', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['signedOn' => SortDirection::Ascending, 'id' => SortDirection::Ascending])]
    private Collection $supporters;

    public function __construct(
        Organization $organization,
        string $purpose,
        string $reasons,
        ?Member $initiator,
        string $initiatorName,
        DateTimeImmutable $startedOn,
        DateTimeImmutable $createdAt,
    ) {
        $this->organization = $organization;
        $this->purpose = $purpose;
        $this->reasons = $reasons;
        $this->initiator = $initiator;
        $this->initiatorName = $initiatorName;
        $this->startedOn = $startedOn->setTime(0, 0);
        $this->createdAt = $createdAt;
        $this->supporters = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOrganization(): Organization
    {
        return $this->organization;
    }

    public function getPurpose(): string
    {
        return $this->purpose;
    }

    public function getReasons(): string
    {
        return $this->reasons;
    }

    public function getInitiator(): ?Member
    {
        return $this->initiator;
    }

    public function getInitiatorName(): string
    {
        return $this->initiatorName;
    }

    public function getStartedOn(): DateTimeImmutable
    {
        return $this->startedOn;
    }

    public function getAssembly(): ?Assembly
    {
        return $this->assembly;
    }

    public function link(?Assembly $assembly): void
    {
        $this->assembly = $assembly;
    }

    public function getRefusedOn(): ?DateTimeImmutable
    {
        return $this->refusedOn;
    }

    public function getRefusalReason(): ?string
    {
        return $this->refusalReason;
    }

    public function refuse(DateTimeImmutable $on, string $reason): void
    {
        $this->refusedOn = $on->setTime(0, 0);
        $this->refusalReason = $reason;
    }

    public function getWithdrawnOn(): ?DateTimeImmutable
    {
        return $this->withdrawnOn;
    }

    public function withdraw(DateTimeImmutable $on): void
    {
        $this->withdrawnOn = $on->setTime(0, 0);
    }

    public function isConvened(): bool
    {
        $state = $this->assembly?->getStoredState();

        return $state === AssemblyState::Convened;
    }

    public function isClosed(): bool
    {
        return $this->refusedOn !== null || $this->withdrawnOn !== null || $this->isConvened();
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * @return list<Supporter>
     */
    public function getSupporters(): array
    {
        return array_values($this->supporters->toArray());
    }

    public function addSupporter(Supporter $supporter): void
    {
        $this->supporters->add($supporter);
    }

    public function removeSupporter(Supporter $supporter): void
    {
        $this->supporters->removeElement($supporter);
    }

    public function supporterFor(Member $member): ?Supporter
    {
        foreach ($this->supporters as $supporter) {
            if ($supporter->getMember() === $member) {
                return $supporter;
            }
        }

        return null;
    }

    public function restore(?DateTimeImmutable $refusedOn, ?string $refusalReason, ?DateTimeImmutable $withdrawnOn): void
    {
        $this->refusedOn = $refusedOn?->setTime(0, 0);
        $this->refusalReason = $refusalReason;
        $this->withdrawnOn = $withdrawnOn?->setTime(0, 0);
    }

    public function pseudonymiseInitiator(): void
    {
        $this->initiatorName = '';
    }
}
