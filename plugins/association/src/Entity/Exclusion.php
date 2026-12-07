<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'plg_association_exclusion')]
#[ORM\UniqueConstraint(name: 'uniq_association_exclusion_voter', columns: ['resolution_id', 'voter_id'])]
class Exclusion
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Resolution::class, inversedBy: 'exclusions')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Resolution $resolution;

    #[ORM\ManyToOne(targetEntity: Elector::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Elector $voter;

    #[ORM\Column(length: 191)]
    private string $reason;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    public function __construct(Resolution $resolution, Elector $voter, string $reason, DateTimeImmutable $createdAt)
    {
        $this->resolution = $resolution;
        $this->voter = $voter;
        $this->reason = $reason;
        $this->createdAt = $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getResolution(): Resolution
    {
        return $this->resolution;
    }

    public function getVoter(): Elector
    {
        return $this->voter;
    }

    public function getReason(): string
    {
        return $this->reason;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
