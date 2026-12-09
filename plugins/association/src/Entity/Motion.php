<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use App\Entity\User;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\MotionRepository;

#[ORM\Entity(repositoryClass: MotionRepository::class)]
#[ORM\Table(name: 'plg_association_motion')]
#[ORM\UniqueConstraint(name: 'uniq_association_motion_number', columns: ['organization_id', 'number'])]
class Motion
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Organization $organization;

    #[ORM\ManyToOne(targetEntity: Assembly::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Assembly $assembly;

    #[ORM\ManyToOne(targetEntity: Member::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Member $member;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $enteredBy;

    #[ORM\Column]
    private int $number;

    #[ORM\Column(length: 24, enumType: MotionKind::class)]
    private MotionKind $kind;

    #[ORM\Column(length: 16, enumType: MotionChannel::class)]
    private MotionChannel $channel;

    #[ORM\Column]
    private bool $urgent;

    #[ORM\Column(length: 191)]
    private string $title;

    #[ORM\Column(type: Types::TEXT)]
    private string $wording;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $reasoning;

    #[ORM\Column]
    private DateTimeImmutable $receivedAt;

    #[ORM\Column(length: 16, enumType: MotionState::class)]
    private MotionState $state = MotionState::Received;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $decidedAt = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $decidedBy = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $refusalReason = null;

    #[ORM\OneToOne(targetEntity: AgendaItem::class, inversedBy: 'motion')]
    #[ORM\JoinColumn(nullable: true, unique: true, onDelete: 'SET NULL')]
    private ?AgendaItem $agendaItem = null;

    public function __construct(
        Member $member,
        ?Assembly $assembly,
        int $number,
        MotionKind $kind,
        MotionChannel $channel,
        bool $urgent,
        string $title,
        string $wording,
        ?string $reasoning,
        DateTimeImmutable $receivedAt,
        ?User $enteredBy,
    ) {
        $this->organization = $member->getOrganization();
        $this->member = $member;
        $this->assembly = $assembly;
        $this->number = $number;
        $this->kind = $kind;
        $this->channel = $channel;
        $this->urgent = $urgent;
        $this->title = $title;
        $this->wording = $wording;
        $this->reasoning = $reasoning;
        $this->receivedAt = $receivedAt;
        $this->enteredBy = $enteredBy;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOrganization(): Organization
    {
        return $this->organization;
    }

    public function getAssembly(): ?Assembly
    {
        return $this->assembly;
    }

    public function getMember(): Member
    {
        return $this->member;
    }

    public function getEnteredBy(): ?User
    {
        return $this->enteredBy;
    }

    public function getNumber(): int
    {
        return $this->number;
    }

    public function getKind(): MotionKind
    {
        return $this->kind;
    }

    public function setKind(MotionKind $kind): void
    {
        $this->kind = $kind;
    }

    public function getChannel(): MotionChannel
    {
        return $this->channel;
    }

    public function isUrgent(): bool
    {
        return $this->urgent;
    }

    public function setUrgent(bool $urgent): void
    {
        $this->urgent = $urgent;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): void
    {
        $this->title = $title;
    }

    public function getWording(): string
    {
        return $this->wording;
    }

    public function setWording(string $wording): void
    {
        $this->wording = $wording;
    }

    public function getReasoning(): ?string
    {
        return $this->reasoning;
    }

    public function setReasoning(?string $reasoning): void
    {
        $this->reasoning = $reasoning;
    }

    public function getReceivedAt(): DateTimeImmutable
    {
        return $this->receivedAt;
    }

    public function getState(): MotionState
    {
        return $this->state;
    }

    public function isReceived(): bool
    {
        return $this->state === MotionState::Received;
    }

    public function isAdmitted(): bool
    {
        return $this->state === MotionState::Admitted;
    }

    public function getDecidedAt(): ?DateTimeImmutable
    {
        return $this->decidedAt;
    }

    public function getDecidedBy(): ?User
    {
        return $this->decidedBy;
    }

    public function getRefusalReason(): ?string
    {
        return $this->refusalReason;
    }

    public function getAgendaItem(): ?AgendaItem
    {
        return $this->agendaItem;
    }

    public function admit(Assembly $assembly, AgendaItem $item, ?User $by, DateTimeImmutable $now): void
    {
        $this->assembly = $assembly;
        $this->agendaItem = $item;
        $item->setMotion($this);
        $this->decide(MotionState::Admitted, $by, $now);
    }

    public function refuse(string $reason, ?User $by, DateTimeImmutable $now): void
    {
        $this->refusalReason = $reason;
        $this->decide(MotionState::Refused, $by, $now);
    }

    public function withdraw(?User $by, DateTimeImmutable $now): void
    {
        $this->decide(MotionState::Withdrawn, $by, $now);
    }

    public function carry(): void
    {
        $this->assembly = null;
    }

    public function reopen(): void
    {
        $this->agendaItem?->setMotion(null);
        $this->agendaItem = null;
        $this->state = MotionState::Received;
        $this->decidedAt = null;
        $this->decidedBy = null;
    }

    public function returnToInbox(): void
    {
        $this->reopen();
        $this->assembly = null;
    }

    private function decide(MotionState $state, ?User $by, DateTimeImmutable $now): void
    {
        $this->state = $state;
        $this->decidedBy = $by;
        $this->decidedAt = $now;
    }
}
