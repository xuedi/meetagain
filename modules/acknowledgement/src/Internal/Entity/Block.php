<?php declare(strict_types=1);

namespace Module\Acknowledgement\Internal\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'mod_acknowledgement_block')]
#[ORM\UniqueConstraint(name: 'uniq_acknowledgement_block_position', columns: ['version_id', 'locale', 'position'])]
class Block
{
    private const int MEDIUMTEXT = 16_777_215;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /**
     * @param array<array-key, mixed> $payload
     */
    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'blocks')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Version $version,
        #[ORM\Column(length: 2)]
        private string $locale,
        #[ORM\Column]
        private int $position,
        #[ORM\Column(length: 32)]
        private string $type,
        #[ORM\Column]
        private array $payload,
        #[ORM\Column(type: Types::TEXT, length: self::MEDIUMTEXT)]
        private string $plainText,
        #[ORM\Column(length: 64)]
        private string $checksum,
    ) {}

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getVersion(): Version
    {
        return $this->version;
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function getType(): string
    {
        return $this->type;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function getPayload(): array
    {
        return $this->payload;
    }

    public function getPlainText(): string
    {
        return $this->plainText;
    }

    public function getChecksum(): string
    {
        return $this->checksum;
    }
}
