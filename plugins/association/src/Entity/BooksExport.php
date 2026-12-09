<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\BooksExportRepository;

#[ORM\Entity(repositoryClass: BooksExportRepository::class)]
#[ORM\Table(name: 'plg_association_books_export')]
class BooksExport
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Organization $organization;

    #[ORM\Column(length: 32)]
    private string $exporter;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private DateTimeImmutable $rangeStart;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private DateTimeImmutable $rangeEnd;

    #[ORM\Column]
    private bool $fixed;

    #[ORM\Column]
    private int $bookingCount;

    #[ORM\Column(length: 191)]
    private string $exportedBy;

    #[ORM\Column]
    private DateTimeImmutable $exportedAt;

    public function __construct(
        Organization $organization,
        string $exporter,
        DateTimeImmutable $rangeStart,
        DateTimeImmutable $rangeEnd,
        bool $fixed,
        int $bookingCount,
        string $exportedBy,
        DateTimeImmutable $exportedAt,
    ) {
        $this->organization = $organization;
        $this->exporter = $exporter;
        $this->rangeStart = $rangeStart->setTime(0, 0);
        $this->rangeEnd = $rangeEnd->setTime(0, 0);
        $this->fixed = $fixed;
        $this->bookingCount = $bookingCount;
        $this->exportedBy = $exportedBy;
        $this->exportedAt = $exportedAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOrganization(): Organization
    {
        return $this->organization;
    }

    public function getExporter(): string
    {
        return $this->exporter;
    }

    public function getRangeStart(): DateTimeImmutable
    {
        return $this->rangeStart;
    }

    public function getRangeEnd(): DateTimeImmutable
    {
        return $this->rangeEnd;
    }

    public function isFixed(): bool
    {
        return $this->fixed;
    }

    public function getBookingCount(): int
    {
        return $this->bookingCount;
    }

    public function getExportedBy(): string
    {
        return $this->exportedBy;
    }

    public function getExportedAt(): DateTimeImmutable
    {
        return $this->exportedAt;
    }
}
