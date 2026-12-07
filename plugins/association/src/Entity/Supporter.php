<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use App\Entity\User;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'plg_association_supporter')]
#[ORM\UniqueConstraint(name: 'uniq_association_supporter_member', columns: ['demand_id', 'member_id'])]
class Supporter
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Demand::class, inversedBy: 'supporters')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Demand $demand;

    #[ORM\ManyToOne(targetEntity: Member::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Member $member;

    #[ORM\Column(length: 191)]
    private string $name;

    #[ORM\Column]
    private int $memberNumber;

    #[ORM\Column(length: 8, enumType: SupportChannel::class)]
    private SupportChannel $channel;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private DateTimeImmutable $signedOn;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $recordedBy;

    public function __construct(
        Demand $demand,
        ?Member $member,
        string $name,
        int $memberNumber,
        SupportChannel $channel,
        DateTimeImmutable $signedOn,
        ?User $recordedBy,
    ) {
        $this->demand = $demand;
        $this->member = $member;
        $this->name = $name;
        $this->memberNumber = $memberNumber;
        $this->channel = $channel;
        $this->signedOn = $signedOn->setTime(0, 0);
        $this->recordedBy = $recordedBy;
    }

    public static function of(Demand $demand, Member $member, SupportChannel $channel, DateTimeImmutable $signedOn, ?User $recordedBy): self
    {
        return new self($demand, $member, $member->getDisplayName(), $member->getMemberNumber(), $channel, $signedOn, $recordedBy);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDemand(): Demand
    {
        return $this->demand;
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

    public function getChannel(): SupportChannel
    {
        return $this->channel;
    }

    public function isOnPaper(): bool
    {
        return $this->channel === SupportChannel::Paper;
    }

    public function getSignedOn(): DateTimeImmutable
    {
        return $this->signedOn;
    }

    public function getRecordedBy(): ?User
    {
        return $this->recordedBy;
    }

    public function pseudonymise(): void
    {
        $this->name = '';
    }
}
