<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\RetentionHoldRepository;

#[ORM\Entity(repositoryClass: RetentionHoldRepository::class)]
#[ORM\Table(name: 'plg_association_retention_hold')]
class RetentionHold
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Organization $organization;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $year;

    #[ORM\Column(length: 32, enumType: HoldReason::class)]
    private HoldReason $reason;

    #[ORM\Column(length: 191, nullable: true)]
    private ?string $note;

    #[ORM\Column(length: 191)]
    private string $createdBy;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    public function __construct(Organization $organization, int $year, HoldReason $reason, ?string $note, string $createdBy, DateTimeImmutable $createdAt)
    {
        $this->organization = $organization;
        $this->year = $year;
        $this->reason = $reason;
        $this->note = $note === null ? null : mb_substr($note, 0, 191);
        $this->createdBy = $createdBy;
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

    public function getYear(): int
    {
        return $this->year;
    }

    public function getReason(): HoldReason
    {
        return $this->reason;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function getCreatedBy(): string
    {
        return $this->createdBy;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
