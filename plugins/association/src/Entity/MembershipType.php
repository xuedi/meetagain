<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\MembershipTypeRepository;

#[ORM\Entity(repositoryClass: MembershipTypeRepository::class)]
#[ORM\Table(name: 'plg_association_membership_type')]
class MembershipType
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Organization $organization;

    #[ORM\Column(length: 191)]
    private string $name = '';

    #[ORM\Column(options: ['default' => true])]
    private bool $votingRight = true;

    #[ORM\Column(options: ['default' => false])]
    private bool $archived = false;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    public function __construct(Organization $organization, DateTimeImmutable $createdAt)
    {
        $this->organization = $organization;
        $this->createdAt = $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOrganization(): Organization
    {
        return $this->organization;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function hasVotingRight(): bool
    {
        return $this->votingRight;
    }

    public function setVotingRight(bool $votingRight): void
    {
        $this->votingRight = $votingRight;
    }

    public function isArchived(): bool
    {
        return $this->archived;
    }

    public function setArchived(bool $archived): void
    {
        $this->archived = $archived;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
