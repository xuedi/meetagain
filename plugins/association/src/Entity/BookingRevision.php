<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\BookingRevisionRepository;

#[ORM\Entity(repositoryClass: BookingRevisionRepository::class)]
#[ORM\Table(name: 'plg_association_booking_revision')]
class BookingRevision
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Booking::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Booking $booking;

    /**
     * @var array<string, int|string|null>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $previous;

    #[ORM\Column(length: 191)]
    private string $changedBy;

    #[ORM\Column]
    private DateTimeImmutable $changedAt;

    /**
     * @param array<string, int|string|null> $previous
     */
    public function __construct(Booking $booking, array $previous, string $changedBy, DateTimeImmutable $changedAt)
    {
        $this->booking = $booking;
        $this->previous = $previous;
        $this->changedBy = $changedBy;
        $this->changedAt = $changedAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getBooking(): Booking
    {
        return $this->booking;
    }

    /**
     * @return array<string, int|string|null>
     */
    public function getPrevious(): array
    {
        return $this->previous;
    }

    public function getChangedBy(): string
    {
        return $this->changedBy;
    }

    public function getChangedAt(): DateTimeImmutable
    {
        return $this->changedAt;
    }
}
