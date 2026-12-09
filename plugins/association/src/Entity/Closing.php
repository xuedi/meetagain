<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\ClosingRepository;

#[ORM\Entity(repositoryClass: ClosingRepository::class)]
#[ORM\Table(name: 'plg_association_closing')]
#[ORM\UniqueConstraint(name: 'uniq_association_closing_through', columns: ['organization_id', 'closed_through'])]
class Closing
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Organization $organization;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private DateTimeImmutable $closedThrough;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $previousThrough;

    #[ORM\Column(length: 64)]
    private string $checksum;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $previousChecksum;

    #[ORM\Column]
    private int $bookingCount;

    #[ORM\Column(length: 191)]
    private string $closedBy;

    #[ORM\Column]
    private DateTimeImmutable $closedAt;

    public function __construct(
        Organization $organization,
        DateTimeImmutable $closedThrough,
        ?DateTimeImmutable $previousThrough,
        string $checksum,
        ?string $previousChecksum,
        int $bookingCount,
        string $closedBy,
        DateTimeImmutable $closedAt,
    ) {
        $this->organization = $organization;
        $this->closedThrough = $closedThrough->setTime(0, 0);
        $this->previousThrough = $previousThrough?->setTime(0, 0);
        $this->checksum = $checksum;
        $this->previousChecksum = $previousChecksum;
        $this->bookingCount = $bookingCount;
        $this->closedBy = $closedBy;
        $this->closedAt = $closedAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOrganization(): Organization
    {
        return $this->organization;
    }

    public function getClosedThrough(): DateTimeImmutable
    {
        return $this->closedThrough;
    }

    public function getPreviousThrough(): ?DateTimeImmutable
    {
        return $this->previousThrough;
    }

    public function getChecksum(): string
    {
        return $this->checksum;
    }

    public function getPreviousChecksum(): ?string
    {
        return $this->previousChecksum;
    }

    public function reseal(string $checksum, ?string $previousChecksum): void
    {
        $this->checksum = $checksum;
        $this->previousChecksum = $previousChecksum;
    }

    public function getBookingCount(): int
    {
        return $this->bookingCount;
    }

    public function getClosedBy(): string
    {
        return $this->closedBy;
    }

    public function getClosedAt(): DateTimeImmutable
    {
        return $this->closedAt;
    }
}
