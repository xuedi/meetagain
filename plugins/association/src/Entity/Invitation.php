<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use App\Entity\User;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\InvitationRepository;

#[ORM\Entity(repositoryClass: InvitationRepository::class)]
#[ORM\Table(name: 'plg_association_invitation')]
#[ORM\UniqueConstraint(name: 'uniq_association_invitation_member', columns: ['member_id'])]
#[ORM\UniqueConstraint(name: 'uniq_association_invitation_token', columns: ['token_hash'])]
class Invitation
{
    public const string LIFETIME = '+14 days';

    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Member::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Member $member;

    #[ORM\Column(length: 64)]
    private string $tokenHash;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $sentBy;

    #[ORM\Column]
    private DateTimeImmutable $sentAt;

    #[ORM\Column]
    private DateTimeImmutable $expiresAt;

    public function __construct(Member $member, string $tokenHash, ?User $sentBy, DateTimeImmutable $now)
    {
        $this->member = $member;
        $this->tokenHash = $tokenHash;
        $this->sentBy = $sentBy;
        $this->sentAt = $now;
        $this->expiresAt = $now->modify(self::LIFETIME);
    }

    public function renew(string $tokenHash, ?User $sentBy, DateTimeImmutable $now): void
    {
        $this->tokenHash = $tokenHash;
        $this->sentBy = $sentBy;
        $this->sentAt = $now;
        $this->expiresAt = $now->modify(self::LIFETIME);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMember(): Member
    {
        return $this->member;
    }

    public function getTokenHash(): string
    {
        return $this->tokenHash;
    }

    public function getSentBy(): ?User
    {
        return $this->sentBy;
    }

    public function getSentAt(): DateTimeImmutable
    {
        return $this->sentAt;
    }

    public function getExpiresAt(): DateTimeImmutable
    {
        return $this->expiresAt;
    }
}
