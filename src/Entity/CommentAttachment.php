<?php declare(strict_types=1);

namespace App\Entity;

use App\Repository\CommentAttachmentRepository;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: CommentAttachmentRepository::class)]
class CommentAttachment
{
    public const int MAX_NAME_LENGTH = 255;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'attachments')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Comment $comment = null;

    #[ORM\Column]
    private int $position = 0;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $uploader = null;

    #[ORM\Column(length: self::MAX_NAME_LENGTH)]
    private string $originalName = '';

    #[ORM\Column(length: 100)]
    private string $mimeType = '';

    #[ORM\Column]
    private int $size = 0;

    #[ORM\Column(length: 64)]
    private string $keyId = '';

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $storageKey = null;

    #[ORM\Column(nullable: true)]
    private ?int $width = null;

    #[ORM\Column(nullable: true)]
    private ?int $height = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $thumbnailKey = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $displayKey = null;

    #[ORM\Column(options: ['default' => 0])]
    private int $renditionSize = 0;

    #[ORM\Column]
    private ?DateTimeImmutable $createdAt = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getComment(): ?Comment
    {
        return $this->comment;
    }

    public function setComment(?Comment $comment): static
    {
        $this->comment = $comment;

        return $this;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

        return $this;
    }

    public function getUploader(): ?User
    {
        return $this->uploader;
    }

    public function setUploader(?User $uploader): static
    {
        $this->uploader = $uploader;

        return $this;
    }

    public function getOriginalName(): string
    {
        return $this->originalName;
    }

    public function setOriginalName(string $originalName): static
    {
        $this->originalName = $originalName;

        return $this;
    }

    public function getMimeType(): string
    {
        return $this->mimeType;
    }

    public function setMimeType(string $mimeType): static
    {
        $this->mimeType = $mimeType;

        return $this;
    }

    public function getSize(): int
    {
        return $this->size;
    }

    public function setSize(int $size): static
    {
        $this->size = $size;

        return $this;
    }

    public function getKeyId(): string
    {
        return $this->keyId;
    }

    public function setKeyId(string $keyId): static
    {
        $this->keyId = $keyId;

        return $this;
    }

    public function getStorageKey(): ?string
    {
        return $this->storageKey;
    }

    public function setStorageKey(?string $storageKey): static
    {
        $this->storageKey = $storageKey;

        return $this;
    }

    public function getWidth(): ?int
    {
        return $this->width;
    }

    public function getHeight(): ?int
    {
        return $this->height;
    }

    public function setDimensions(?int $width, ?int $height): static
    {
        $this->width = $width;
        $this->height = $height;

        return $this;
    }

    public function getThumbnailKey(): ?string
    {
        return $this->thumbnailKey;
    }

    public function setThumbnailKey(?string $thumbnailKey): static
    {
        $this->thumbnailKey = $thumbnailKey;

        return $this;
    }

    public function getDisplayKey(): ?string
    {
        return $this->displayKey;
    }

    public function setDisplayKey(?string $displayKey): static
    {
        $this->displayKey = $displayKey;

        return $this;
    }

    public function getRenditionSize(): int
    {
        return $this->renditionSize;
    }

    public function setRenditionSize(int $renditionSize): static
    {
        $this->renditionSize = $renditionSize;

        return $this;
    }

    public function getCreatedAt(): ?DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    public function isImage(): bool
    {
        return $this->thumbnailKey !== null && $this->displayKey !== null;
    }

    public function isRemoved(): bool
    {
        return $this->storageKey === null;
    }

    /**
     * @return list<string>
     */
    public function storedKeys(): array
    {
        $keys = [];
        foreach ([$this->storageKey, $this->thumbnailKey, $this->displayKey] as $key) {
            if ($key !== null) {
                $keys[] = $key;
            }
        }

        return $keys;
    }
}
