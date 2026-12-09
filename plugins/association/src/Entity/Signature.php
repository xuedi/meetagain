<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use App\Entity\User;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'plg_association_signature')]
#[ORM\UniqueConstraint(name: 'uniq_association_signature_role', columns: ['minutes_id', 'role'])]
class Signature
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Minutes::class, inversedBy: 'signatures')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Minutes $minutes;

    #[ORM\Column(length: 16, enumType: SignatureRole::class)]
    private SignatureRole $role;

    #[ORM\ManyToOne(targetEntity: Member::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Member $member;

    #[ORM\Column(length: 191)]
    private string $name;

    #[ORM\Column(length: 8, enumType: SignatureKind::class)]
    private SignatureKind $kind;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $account;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private DateTimeImmutable $signedOn;

    #[ORM\Column]
    private DateTimeImmutable $recordedAt;

    #[ORM\Column(length: 64)]
    private string $checksum;

    public function __construct(
        Minutes $minutes,
        SignatureRole $role,
        ?Member $member,
        string $name,
        SignatureKind $kind,
        ?User $account,
        DateTimeImmutable $signedOn,
        DateTimeImmutable $recordedAt,
        string $checksum,
    ) {
        $this->minutes = $minutes;
        $this->role = $role;
        $this->member = $member;
        $this->name = $name;
        $this->kind = $kind;
        $this->account = $account;
        $this->signedOn = $signedOn->setTime(0, 0);
        $this->recordedAt = $recordedAt;
        $this->checksum = $checksum;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMinutes(): Minutes
    {
        return $this->minutes;
    }

    public function getRole(): SignatureRole
    {
        return $this->role;
    }

    public function getMember(): ?Member
    {
        return $this->member;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getKind(): SignatureKind
    {
        return $this->kind;
    }

    public function isOnline(): bool
    {
        return $this->kind === SignatureKind::Online;
    }

    public function getAccount(): ?User
    {
        return $this->account;
    }

    public function getSignedOn(): DateTimeImmutable
    {
        return $this->signedOn;
    }

    public function getRecordedAt(): DateTimeImmutable
    {
        return $this->recordedAt;
    }

    public function getChecksum(): string
    {
        return $this->checksum;
    }

    public function rename(string $name): void
    {
        $this->name = $name;
    }
}
