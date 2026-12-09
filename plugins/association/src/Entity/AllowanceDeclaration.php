<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\AllowanceDeclarationRepository;

#[ORM\Entity(repositoryClass: AllowanceDeclarationRepository::class)]
#[ORM\Table(name: 'plg_association_allowance_declaration')]
class AllowanceDeclaration
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Organization $organization;

    #[ORM\ManyToOne(targetEntity: Member::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?Member $member;

    #[ORM\ManyToOne(targetEntity: Contact::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?Contact $contact;

    #[ORM\Column(length: 32)]
    private string $kind;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $year;

    #[ORM\Column(options: ['default' => 0])]
    private int $elsewhere = 0;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $requestedOn = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $signedOn = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $online = false;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $body = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $checksum = null;

    #[ORM\Column(length: 191, nullable: true)]
    private ?string $recordedBy = null;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    public function __construct(Organization $organization, ?Member $member, ?Contact $contact, string $kind, int $year, DateTimeImmutable $createdAt)
    {
        $this->organization = $organization;
        $this->member = $member;
        $this->contact = $contact;
        $this->kind = $kind;
        $this->year = $year;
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

    public function getMember(): ?Member
    {
        return $this->member;
    }

    public function getContact(): ?Contact
    {
        return $this->contact;
    }

    public function getRecipientName(): string
    {
        return $this->member?->getDisplayName() ?? $this->contact?->getName() ?? '';
    }

    public function getRecipientKey(): string
    {
        return $this->member !== null ? 'm' . $this->member->getId() : 'c' . $this->contact?->getId();
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    public function getYear(): int
    {
        return $this->year;
    }

    public function getElsewhere(): int
    {
        return $this->elsewhere;
    }

    public function setElsewhere(int $elsewhere): void
    {
        $this->elsewhere = $elsewhere;
    }

    public function getRequestedOn(): ?DateTimeImmutable
    {
        return $this->requestedOn;
    }

    public function setRequestedOn(?DateTimeImmutable $requestedOn): void
    {
        $this->requestedOn = $requestedOn?->setTime(0, 0);
    }

    public function getSignedOn(): ?DateTimeImmutable
    {
        return $this->signedOn;
    }

    public function isSigned(): bool
    {
        return $this->signedOn !== null;
    }

    public function isOnline(): bool
    {
        return $this->online;
    }

    public function sign(DateTimeImmutable $signedOn, bool $online, string $body, string $checksum, string $recordedBy): void
    {
        $this->signedOn = $signedOn->setTime(0, 0);
        $this->online = $online;
        $this->body = $body;
        $this->checksum = $checksum;
        $this->recordedBy = $recordedBy;
    }

    public function replaceBody(string $body, string $checksum): void
    {
        $this->body = $body;
        $this->checksum = $checksum;
    }

    public function getBody(): ?string
    {
        return $this->body;
    }

    public function getChecksum(): ?string
    {
        return $this->checksum;
    }

    public function getRecordedBy(): ?string
    {
        return $this->recordedBy;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
