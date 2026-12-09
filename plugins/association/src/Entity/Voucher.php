<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\VoucherRepository;

#[ORM\Entity(repositoryClass: VoucherRepository::class)]
#[ORM\Table(name: 'plg_association_voucher')]
class Voucher
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Booking::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Booking $booking;

    #[ORM\Column(length: 191)]
    private string $fileName;

    #[ORM\Column(length: 64)]
    private string $mimeType;

    #[ORM\Column]
    private int $size;

    #[ORM\Column(length: 64)]
    private string $checksum;

    #[ORM\Column(length: 191, unique: true)]
    private string $storageKey;

    #[ORM\Column(length: 191)]
    private string $uploadedBy;

    #[ORM\Column]
    private DateTimeImmutable $uploadedAt;

    public function __construct(
        Booking $booking,
        string $fileName,
        string $mimeType,
        int $size,
        string $checksum,
        string $storageKey,
        string $uploadedBy,
        DateTimeImmutable $uploadedAt,
    ) {
        $this->booking = $booking;
        $this->fileName = mb_substr($fileName, 0, 191);
        $this->mimeType = $mimeType;
        $this->size = $size;
        $this->checksum = $checksum;
        $this->storageKey = $storageKey;
        $this->uploadedBy = $uploadedBy;
        $this->uploadedAt = $uploadedAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getBooking(): Booking
    {
        return $this->booking;
    }

    public function getFileName(): string
    {
        return $this->fileName;
    }

    public function getMimeType(): string
    {
        return $this->mimeType;
    }

    public function getSize(): int
    {
        return $this->size;
    }

    public function getChecksum(): string
    {
        return $this->checksum;
    }

    public function replaceContent(string $checksum, int $size, string $mimeType): void
    {
        $this->checksum = $checksum;
        $this->size = $size;
        $this->mimeType = $mimeType;
    }

    public function getStorageKey(): string
    {
        return $this->storageKey;
    }

    public function getUploadedBy(): string
    {
        return $this->uploadedBy;
    }

    public function getUploadedAt(): DateTimeImmutable
    {
        return $this->uploadedAt;
    }
}
