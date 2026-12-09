<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use App\Entity\User;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\MeetingRepository;
use SortDirection;

#[ORM\Entity(repositoryClass: MeetingRepository::class)]
#[ORM\Table(name: 'plg_association_meeting')]
class Meeting
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne(targetEntity: Assembly::class, inversedBy: 'meeting')]
    #[ORM\JoinColumn(nullable: false, unique: true, onDelete: 'CASCADE')]
    private Assembly $assembly;

    #[ORM\Column]
    private DateTimeImmutable $openedAt;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $closedAt = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $openedBy;

    #[ORM\ManyToOne(targetEntity: Member::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Member $chair;

    #[ORM\Column(length: 191)]
    private string $chairName;

    #[ORM\ManyToOne(targetEntity: Member::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Member $minuteTaker;

    #[ORM\Column(length: 191, nullable: true)]
    private ?string $minuteTakerName;

    #[ORM\Column]
    private int $electorate = 0;

    #[ORM\Column(length: 191, nullable: true)]
    private ?string $bylawsLabel;

    #[ORM\Column(length: 8)]
    private string $jurisdiction;

    #[ORM\Column(length: 32)]
    private string $rulebookVersion;

    #[ORM\Column(nullable: true)]
    private ?int $quorumPercent;

    #[ORM\Column(nullable: true)]
    private ?int $proxiesPerHolder;

    /** @var Collection<int, Elector> */
    #[ORM\OneToMany(targetEntity: Elector::class, mappedBy: 'meeting', cascade: ['persist'])]
    #[ORM\OrderBy(['memberNumber' => SortDirection::Ascending])]
    private Collection $voters;

    /** @var Collection<int, Resolution> */
    #[ORM\OneToMany(targetEntity: Resolution::class, mappedBy: 'meeting', cascade: ['persist'])]
    #[ORM\OrderBy(['position' => SortDirection::Ascending, 'id' => SortDirection::Ascending])]
    private Collection $resolutions;

    /** @var Collection<int, Minutes> */
    #[ORM\OneToMany(targetEntity: Minutes::class, mappedBy: 'meeting', cascade: ['persist'])]
    #[ORM\OrderBy(['version' => SortDirection::Ascending])]
    private Collection $minutes;

    public function __construct(
        Assembly $assembly,
        DateTimeImmutable $openedAt,
        ?User $openedBy,
        ?Member $chair,
        string $chairName,
        ?Member $minuteTaker,
        ?string $minuteTakerName,
        ?string $bylawsLabel,
        string $jurisdiction,
        string $rulebookVersion,
        ?int $quorumPercent,
        ?int $proxiesPerHolder,
    ) {
        $this->assembly = $assembly;
        $this->openedAt = $openedAt;
        $this->openedBy = $openedBy;
        $this->chair = $chair;
        $this->chairName = $chairName;
        $this->minuteTaker = $minuteTaker;
        $this->minuteTakerName = $minuteTakerName;
        $this->bylawsLabel = $bylawsLabel;
        $this->jurisdiction = $jurisdiction;
        $this->rulebookVersion = $rulebookVersion;
        $this->quorumPercent = $quorumPercent;
        $this->proxiesPerHolder = $proxiesPerHolder;
        $this->voters = new ArrayCollection();
        $this->resolutions = new ArrayCollection();
        $this->minutes = new ArrayCollection();
        $assembly->hold($this);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAssembly(): Assembly
    {
        return $this->assembly;
    }

    public function getOpenedAt(): DateTimeImmutable
    {
        return $this->openedAt;
    }

    public function getClosedAt(): ?DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function isClosed(): bool
    {
        return $this->closedAt !== null;
    }

    public function close(DateTimeImmutable $closedAt): void
    {
        $this->closedAt = $closedAt;
    }

    public function getOpenedBy(): ?User
    {
        return $this->openedBy;
    }

    public function getChair(): ?Member
    {
        return $this->chair;
    }

    public function getChairName(): string
    {
        return $this->chairName;
    }

    public function getMinuteTaker(): ?Member
    {
        return $this->minuteTaker;
    }

    public function getMinuteTakerName(): ?string
    {
        return $this->minuteTakerName;
    }

    public function getElectorate(): int
    {
        return $this->electorate;
    }

    public function getBylawsLabel(): ?string
    {
        return $this->bylawsLabel;
    }

    public function getJurisdiction(): string
    {
        return $this->jurisdiction;
    }

    public function getRulebookVersion(): string
    {
        return $this->rulebookVersion;
    }

    public function getQuorumPercent(): ?int
    {
        return $this->quorumPercent;
    }

    public function areProxiesAllowed(): bool
    {
        return $this->proxiesPerHolder !== null;
    }

    public function getProxiesPerHolder(): ?int
    {
        return $this->proxiesPerHolder;
    }

    /**
     * @return list<Elector>
     */
    public function getVoters(): array
    {
        return array_values($this->voters->toArray());
    }

    public function addVoter(Elector $voter): void
    {
        $this->voters->add($voter);
        $this->electorate = count($this->voters);
    }

    /**
     * @return list<Resolution>
     */
    public function getResolutions(): array
    {
        return array_values($this->resolutions->toArray());
    }

    public function addResolution(Resolution $resolution): void
    {
        $this->resolutions->add($resolution);
    }

    public function removeResolution(Resolution $resolution): void
    {
        $this->resolutions->removeElement($resolution);
    }

    /**
     * @return list<Minutes>
     */
    public function getMinutes(): array
    {
        return array_values($this->minutes->toArray());
    }

    public function addMinutes(Minutes $minutes): void
    {
        $this->minutes->add($minutes);
    }
}
