<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use App\Entity\User;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\BulletinRepository;

#[ORM\Entity(repositoryClass: BulletinRepository::class)]
#[ORM\Table(name: 'plg_association_bulletin')]
#[ORM\Index(name: 'idx_association_bulletin_published', columns: ['organization_id', 'published_on'])]
class Bulletin
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Organization $organization;

    #[ORM\Column(length: 32, enumType: BulletinKind::class)]
    private BulletinKind $kind = BulletinKind::General;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $heldOn = null;

    #[ORM\Column(length: 191)]
    private string $title = '';

    #[ORM\Column(type: Types::TEXT)]
    private string $body = '';

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private DateTimeImmutable $publishedOn;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $createdBy;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    public function __construct(Organization $organization, ?User $createdBy, DateTimeImmutable $now)
    {
        $this->organization = $organization;
        $this->createdBy = $createdBy;
        $this->publishedOn = $now->setTime(0, 0);
        $this->createdAt = $now;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOrganization(): Organization
    {
        return $this->organization;
    }

    public function getKind(): BulletinKind
    {
        return $this->kind;
    }

    public function setKind(BulletinKind $kind): void
    {
        $this->kind = $kind;
    }

    public function isMeetingReport(): bool
    {
        return $this->kind === BulletinKind::GeneralMeeting;
    }

    public function getHeldOn(): ?DateTimeImmutable
    {
        return $this->heldOn;
    }

    public function setHeldOn(?DateTimeImmutable $heldOn): void
    {
        $this->heldOn = $heldOn?->setTime(0, 0);
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): void
    {
        $this->title = $title;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function setBody(string $body): void
    {
        $this->body = $body;
    }

    public function getPublishedOn(): DateTimeImmutable
    {
        return $this->publishedOn;
    }

    public function setPublishedOn(DateTimeImmutable $publishedOn): void
    {
        $this->publishedOn = $publishedOn->setTime(0, 0);
    }

    public function getCreatedBy(): ?User
    {
        return $this->createdBy;
    }

    public function setCreatedBy(?User $createdBy): void
    {
        $this->createdBy = $createdBy;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
