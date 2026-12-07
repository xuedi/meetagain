<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\CandidateRepository;

#[ORM\Entity(repositoryClass: CandidateRepository::class)]
#[ORM\Table(name: 'plg_association_candidate')]
class Candidate
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Resolution::class, inversedBy: 'candidates')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Resolution $resolution;

    #[ORM\ManyToOne(targetEntity: Member::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Member $member;

    #[ORM\Column(length: 191)]
    private string $name;

    #[ORM\Column]
    private int $roomVotes = 0;

    #[ORM\Column]
    private int $onlineVotes = 0;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $acceptedOn = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $refusedOn = null;

    #[ORM\Column]
    private bool $elected = false;

    #[ORM\ManyToOne(targetEntity: Term::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Term $term = null;

    public function __construct(Resolution $resolution, ?Member $member, string $name)
    {
        $this->resolution = $resolution;
        $this->member = $member;
        $this->name = $name;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getResolution(): Resolution
    {
        return $this->resolution;
    }

    public function getMember(): ?Member
    {
        return $this->member;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getRoomVotes(): int
    {
        return $this->roomVotes;
    }

    public function setRoomVotes(int $roomVotes): void
    {
        $this->roomVotes = $roomVotes;
    }

    public function getOnlineVotes(): int
    {
        return $this->onlineVotes;
    }

    public function countOnline(int $weight): void
    {
        $this->onlineVotes += $weight;
    }

    public function votes(): int
    {
        return $this->roomVotes + $this->onlineVotes;
    }

    public function getAcceptedOn(): ?DateTimeImmutable
    {
        return $this->acceptedOn;
    }

    public function getRefusedOn(): ?DateTimeImmutable
    {
        return $this->refusedOn;
    }

    public function isAnswered(): bool
    {
        return $this->acceptedOn !== null || $this->refusedOn !== null;
    }

    public function accept(DateTimeImmutable $on): void
    {
        $this->acceptedOn = $on->setTime(0, 0);
        $this->refusedOn = null;
    }

    public function refuse(DateTimeImmutable $on): void
    {
        $this->refusedOn = $on->setTime(0, 0);
        $this->acceptedOn = null;
    }

    public function isElected(): bool
    {
        return $this->elected;
    }

    public function elect(bool $elected): void
    {
        $this->elected = $elected;
    }

    public function getTerm(): ?Term
    {
        return $this->term;
    }

    public function becomes(Term $term): void
    {
        $this->term = $term;
    }

    public function restore(int $onlineVotes, ?DateTimeImmutable $acceptedOn, ?DateTimeImmutable $refusedOn): void
    {
        $this->onlineVotes = $onlineVotes;
        $this->acceptedOn = $acceptedOn?->setTime(0, 0);
        $this->refusedOn = $refusedOn?->setTime(0, 0);
    }

    public function pseudonymise(): void
    {
        $this->name = '';
    }
}
