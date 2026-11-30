<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use App\Entity\User;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\ClaimRepository;

#[ORM\Entity(repositoryClass: ClaimRepository::class)]
#[ORM\Table(name: 'plg_association_claim')]
#[ORM\UniqueConstraint(name: 'uniq_association_claim_user', columns: ['organization_id', 'user_id'])]
class Claim
{
    public const string LIFETIME = '+30 days';
    public const int NOTE_MAX_LENGTH = 500;

    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Organization $organization;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(length: 191)]
    private string $firstName;

    #[ORM\Column(length: 191)]
    private string $lastName;

    #[ORM\Column(nullable: true)]
    private ?int $memberNumber;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $note;

    #[ORM\Column(length: 16, enumType: ClaimState::class)]
    private ClaimState $state = ClaimState::Open;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $decidedAt = null;

    #[ORM\Column]
    private DateTimeImmutable $expiresAt;

    public function __construct(
        Organization $organization,
        User $user,
        string $firstName,
        string $lastName,
        ?int $memberNumber,
        ?string $note,
        DateTimeImmutable $now,
    ) {
        $this->organization = $organization;
        $this->user = $user;
        $this->firstName = $firstName;
        $this->lastName = $lastName;
        $this->memberNumber = $memberNumber;
        $this->note = $note;
        $this->createdAt = $now;
        $this->expiresAt = $now->modify(self::LIFETIME);
    }

    public function decline(DateTimeImmutable $now): void
    {
        $this->state = ClaimState::Declined;
        $this->decidedAt = $now;
        $this->expiresAt = $now->modify(self::LIFETIME);
    }

    public function isOpen(): bool
    {
        return $this->state === ClaimState::Open;
    }

    public function getDisplayName(): string
    {
        return trim($this->firstName . ' ' . $this->lastName);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOrganization(): Organization
    {
        return $this->organization;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getFirstName(): string
    {
        return $this->firstName;
    }

    public function getLastName(): string
    {
        return $this->lastName;
    }

    public function getMemberNumber(): ?int
    {
        return $this->memberNumber;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function getState(): ClaimState
    {
        return $this->state;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getDecidedAt(): ?DateTimeImmutable
    {
        return $this->decidedAt;
    }

    public function getExpiresAt(): DateTimeImmutable
    {
        return $this->expiresAt;
    }
}
