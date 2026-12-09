<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\ElectorRepository;

#[ORM\Entity(repositoryClass: ElectorRepository::class)]
#[ORM\Table(name: 'plg_association_voter')]
#[ORM\UniqueConstraint(name: 'uniq_association_voter_number', columns: ['meeting_id', 'member_number'])]
class Elector
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Meeting::class, inversedBy: 'voters')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Meeting $meeting;

    #[ORM\ManyToOne(targetEntity: Member::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Member $member;

    #[ORM\Column(length: 191)]
    private string $name;

    #[ORM\Column]
    private int $memberNumber;

    #[ORM\Column(length: 8, enumType: Presence::class)]
    private Presence $presence = Presence::Absent;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $checkedInAt = null;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $checkedOutAt = null;

    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Elector $proxyHolder = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $proxyReceivedOn = null;

    public function __construct(Meeting $meeting, ?Member $member, string $name, int $memberNumber)
    {
        $this->meeting = $meeting;
        $this->member = $member;
        $this->name = $name;
        $this->memberNumber = $memberNumber;
    }

    public static function of(Meeting $meeting, Member $member): self
    {
        return new self($meeting, $member, $member->getDisplayName(), $member->getMemberNumber());
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMeeting(): Meeting
    {
        return $this->meeting;
    }

    public function getMember(): ?Member
    {
        return $this->member;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getMemberNumber(): int
    {
        return $this->memberNumber;
    }

    public function getPresence(): Presence
    {
        return $this->presence;
    }

    public function isPresent(): bool
    {
        return $this->presence->isPresent();
    }

    public function getCheckedInAt(): ?DateTimeImmutable
    {
        return $this->checkedInAt;
    }

    public function getCheckedOutAt(): ?DateTimeImmutable
    {
        return $this->checkedOutAt;
    }

    public function checkIn(Presence $presence, DateTimeImmutable $at): void
    {
        $this->presence = $presence;
        $this->checkedInAt = $at;
        $this->checkedOutAt = null;
        $this->proxyHolder = null;
        $this->proxyReceivedOn = null;
    }

    public function checkOut(DateTimeImmutable $at): void
    {
        $this->presence = Presence::Absent;
        $this->checkedOutAt = $at;
    }

    public function restorePresence(Presence $presence, ?DateTimeImmutable $checkedInAt, ?DateTimeImmutable $checkedOutAt): void
    {
        $this->presence = $presence;
        $this->checkedInAt = $checkedInAt;
        $this->checkedOutAt = $checkedOutAt;
    }

    public function getProxyHolder(): ?self
    {
        return $this->proxyHolder;
    }

    public function getProxyReceivedOn(): ?DateTimeImmutable
    {
        return $this->proxyReceivedOn;
    }

    public function grantProxy(?self $holder, ?DateTimeImmutable $receivedOn): void
    {
        $this->proxyHolder = $holder;
        $this->proxyReceivedOn = $receivedOn?->setTime(0, 0);
    }

    public function pseudonymise(): void
    {
        $this->name = '';
    }
}
