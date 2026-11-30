<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\PrivacyNoticeRepository;

#[ORM\Entity(repositoryClass: PrivacyNoticeRepository::class)]
#[ORM\Table(name: 'plg_association_privacy_notice')]
#[ORM\UniqueConstraint(name: 'uniq_association_privacy_notice_version', columns: ['organization_id', 'version'])]
class PrivacyNotice
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Organization $organization;

    #[ORM\Column]
    private int $version;

    #[ORM\Column(length: 8)]
    private string $locale;

    #[ORM\Column(type: Types::TEXT)]
    private string $body;

    #[ORM\Column(length: 64)]
    private string $checksum;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private DateTimeImmutable $publishedOn;

    #[ORM\Column(length: 191)]
    private string $publishedBy;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    public function __construct(
        Organization $organization,
        int $version,
        string $locale,
        string $body,
        DateTimeImmutable $publishedOn,
        string $publishedBy,
        DateTimeImmutable $createdAt,
    ) {
        $this->organization = $organization;
        $this->version = $version;
        $this->locale = $locale;
        $this->body = $body;
        $this->checksum = hash('sha256', $body);
        $this->publishedOn = $publishedOn->setTime(0, 0);
        $this->publishedBy = $publishedBy;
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

    public function getVersion(): int
    {
        return $this->version;
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function getChecksum(): string
    {
        return $this->checksum;
    }

    public function getPublishedOn(): DateTimeImmutable
    {
        return $this->publishedOn;
    }

    public function getPublishedBy(): string
    {
        return $this->publishedBy;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
