<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Jurisdiction\Majority;
use Plugin\Association\Repository\ResolutionRepository;
use SortDirection;

#[ORM\Entity(repositoryClass: ResolutionRepository::class)]
#[ORM\Table(name: 'plg_association_resolution')]
#[ORM\Index(name: 'idx_association_resolution_register', columns: ['register_year', 'register_sequence'])]
class Resolution
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Meeting::class, inversedBy: 'resolutions')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Meeting $meeting;

    #[ORM\ManyToOne(targetEntity: AgendaItem::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private AgendaItem $agendaItem;

    #[ORM\Column(length: 24, enumType: ResolutionKind::class)]
    private ResolutionKind $kind;

    #[ORM\Column(type: Types::TEXT)]
    private string $wording;

    #[ORM\Column]
    private bool $secret = false;

    #[ORM\Column]
    private int $position;

    #[ORM\Column(length: 16, enumType: ResolutionState::class)]
    private ResolutionState $state = ResolutionState::Prepared;

    #[ORM\Column(length: 16, nullable: true, enumType: ResolutionOutcome::class)]
    private ?ResolutionOutcome $outcome = null;

    #[ORM\Column(length: 16, nullable: true, enumType: Majority::class)]
    private ?Majority $majority = null;

    #[ORM\Column(nullable: true)]
    private ?int $weightPresent = null;

    #[ORM\Column]
    private int $roomYes = 0;

    #[ORM\Column]
    private int $roomNo = 0;

    #[ORM\Column]
    private int $roomAbstain = 0;

    #[ORM\Column]
    private int $onlineYes = 0;

    #[ORM\Column]
    private int $onlineNo = 0;

    #[ORM\Column]
    private int $onlineAbstain = 0;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $openedAt = null;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $closedAt = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $correction = null;

    #[ORM\ManyToOne(targetEntity: Office::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Office $office = null;

    #[ORM\Column]
    private int $round = 1;

    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Resolution $previous = null;

    #[ORM\Column(nullable: true)]
    private ?int $registerYear = null;

    #[ORM\Column(nullable: true)]
    private ?int $registerSequence = null;

    /** @var Collection<int, Candidate> */
    #[ORM\OneToMany(targetEntity: Candidate::class, mappedBy: 'resolution', cascade: ['persist'])]
    #[ORM\OrderBy(['id' => SortDirection::Ascending])]
    private Collection $candidates;

    /** @var Collection<int, Assent> */
    #[ORM\OneToMany(targetEntity: Assent::class, mappedBy: 'resolution', cascade: ['persist'])]
    #[ORM\OrderBy(['id' => SortDirection::Ascending])]
    private Collection $assents;

    /** @var Collection<int, Exclusion> */
    #[ORM\OneToMany(targetEntity: Exclusion::class, mappedBy: 'resolution', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => SortDirection::Ascending])]
    private Collection $exclusions;

    public function __construct(Meeting $meeting, AgendaItem $agendaItem, ResolutionKind $kind, string $wording, int $position)
    {
        $this->meeting = $meeting;
        $this->agendaItem = $agendaItem;
        $this->kind = $kind;
        $this->wording = $wording;
        $this->position = $position;
        $this->candidates = new ArrayCollection();
        $this->assents = new ArrayCollection();
        $this->exclusions = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMeeting(): Meeting
    {
        return $this->meeting;
    }

    public function getAgendaItem(): AgendaItem
    {
        return $this->agendaItem;
    }

    public function getKind(): ResolutionKind
    {
        return $this->kind;
    }

    public function isElection(): bool
    {
        return $this->kind === ResolutionKind::Election;
    }

    public function getWording(): string
    {
        return $this->wording;
    }

    public function isSecret(): bool
    {
        return $this->secret;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function getState(): ResolutionState
    {
        return $this->state;
    }

    public function isPrepared(): bool
    {
        return $this->state === ResolutionState::Prepared;
    }

    public function isVoting(): bool
    {
        return $this->state === ResolutionState::Voting;
    }

    public function isAwaiting(): bool
    {
        return $this->state === ResolutionState::Awaiting;
    }

    public function isClosed(): bool
    {
        return $this->state === ResolutionState::Closed;
    }

    public function getOutcome(): ?ResolutionOutcome
    {
        return $this->outcome;
    }

    public function isCarried(): bool
    {
        return $this->outcome === ResolutionOutcome::Carried;
    }

    public function getMajority(): ?Majority
    {
        return $this->majority;
    }

    public function getWeightPresent(): ?int
    {
        return $this->weightPresent;
    }

    public function getRoomYes(): int
    {
        return $this->roomYes;
    }

    public function getRoomNo(): int
    {
        return $this->roomNo;
    }

    public function getRoomAbstain(): int
    {
        return $this->roomAbstain;
    }

    public function getOnlineYes(): int
    {
        return $this->onlineYes;
    }

    public function getOnlineNo(): int
    {
        return $this->onlineNo;
    }

    public function getOnlineAbstain(): int
    {
        return $this->onlineAbstain;
    }

    public function yes(): int
    {
        return $this->roomYes + $this->onlineYes;
    }

    public function no(): int
    {
        return $this->roomNo + $this->onlineNo;
    }

    public function abstain(): int
    {
        return $this->roomAbstain + $this->onlineAbstain;
    }

    public function votesCast(): int
    {
        $candidateVotes = 0;
        foreach ($this->getCandidates() as $candidate) {
            $candidateVotes += $candidate->votes();
        }

        return $this->yes() + $this->no() + $this->abstain() + $candidateVotes;
    }

    public function getOpenedAt(): ?DateTimeImmutable
    {
        return $this->openedAt;
    }

    public function getClosedAt(): ?DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function getCorrection(): ?string
    {
        return $this->correction;
    }

    public function getOffice(): ?Office
    {
        return $this->office;
    }

    public function setOffice(?Office $office): void
    {
        $this->office = $office;
    }

    public function getRegisterYear(): ?int
    {
        return $this->registerYear;
    }

    public function getRegisterSequence(): ?int
    {
        return $this->registerSequence;
    }

    public function registerNumber(): ?string
    {
        if ($this->registerYear === null || $this->registerSequence === null) {
            return null;
        }
        $prefix = $this->meeting->getAssembly()->getBody()->registerPrefix();

        return $prefix . $this->registerYear . '/' . $this->registerSequence;
    }

    public function enter(int $year, int $sequence): void
    {
        $this->registerYear = $year;
        $this->registerSequence = $sequence;
    }

    public function getRound(): int
    {
        return $this->round;
    }

    public function getPrevious(): ?self
    {
        return $this->previous;
    }

    public function followUp(self $previous): void
    {
        $this->previous = $previous;
        $this->round = $previous->getRound() + 1;
        $this->office = $previous->getOffice();
    }

    /**
     * @return list<Candidate>
     */
    public function getCandidates(): array
    {
        return array_values($this->candidates->toArray());
    }

    public function addCandidate(Candidate $candidate): void
    {
        $this->candidates->add($candidate);
    }

    public function electedCandidate(): ?Candidate
    {
        foreach ($this->getCandidates() as $candidate) {
            if ($candidate->isElected()) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * @return list<Assent>
     */
    public function getAssents(): array
    {
        return array_values($this->assents->toArray());
    }

    public function addAssent(Assent $assent): void
    {
        $this->assents->add($assent);
    }

    /**
     * @return list<Exclusion>
     */
    public function getExclusions(): array
    {
        return array_values($this->exclusions->toArray());
    }

    public function exclusionOf(Elector $voter): ?Exclusion
    {
        foreach ($this->exclusions as $exclusion) {
            if ($exclusion->getVoter() === $voter) {
                return $exclusion;
            }
        }

        return null;
    }

    public function isExcluded(Elector $voter): bool
    {
        return $this->exclusionOf($voter) !== null;
    }

    public function exclude(Exclusion $exclusion): void
    {
        $this->exclusions->add($exclusion);
    }

    public function lift(Exclusion $exclusion): void
    {
        $this->exclusions->removeElement($exclusion);
    }

    public function cancel(DateTimeImmutable $at): void
    {
        $this->state = ResolutionState::Closed;
        $this->outcome = null;
        $this->closedAt ??= $at;
    }

    public function admit(int $weight): void
    {
        if ($this->isVoting()) {
            $this->weightPresent = (int) $this->weightPresent + $weight;
        }
    }

    public function open(bool $secret, Majority $majority, int $weightPresent, DateTimeImmutable $at): void
    {
        $this->secret = $secret;
        $this->majority = $majority;
        $this->weightPresent = $weightPresent;
        $this->openedAt = $at;
        $this->state = ResolutionState::Voting;
    }

    public function countRoom(int $yes, int $no, int $abstain): void
    {
        $this->roomYes = $yes;
        $this->roomNo = $no;
        $this->roomAbstain = $abstain;
    }

    public function countOnline(Choice $choice, int $weight): void
    {
        match ($choice) {
            Choice::Yes => $this->onlineYes += $weight,
            Choice::No => $this->onlineNo += $weight,
            Choice::Abstain => $this->onlineAbstain += $weight,
        };
    }

    public function await(): void
    {
        $this->state = ResolutionState::Awaiting;
    }

    public function decide(ResolutionOutcome $outcome, DateTimeImmutable $at): void
    {
        $this->outcome = $outcome;
        $this->state = ResolutionState::Closed;
        $this->closedAt ??= $at;
    }

    public function correct(string $reason): void
    {
        $this->correction = $reason;
    }

    /**
     * @param array{secret: bool, majority: ?Majority, weightPresent: ?int, online: array{0: int, 1: int, 2: int}, openedAt: ?DateTimeImmutable, closedAt: ?DateTimeImmutable, correction: ?string, round: int} $record
     */
    public function restore(ResolutionState $state, ?ResolutionOutcome $outcome, array $record): void
    {
        $this->state = $state;
        $this->outcome = $outcome;
        $this->secret = $record['secret'];
        $this->majority = $record['majority'];
        $this->weightPresent = $record['weightPresent'];
        [$this->onlineYes, $this->onlineNo, $this->onlineAbstain] = $record['online'];
        $this->openedAt = $record['openedAt'];
        $this->closedAt = $record['closedAt'];
        $this->correction = $record['correction'];
        $this->round = $record['round'];
    }

    public function restorePrevious(?self $previous): void
    {
        $this->previous = $previous;
    }
}
