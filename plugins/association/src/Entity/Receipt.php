<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\ReceiptRepository;

#[ORM\Entity(repositoryClass: ReceiptRepository::class)]
#[ORM\Table(name: 'plg_association_receipt')]
#[ORM\UniqueConstraint(name: 'uniq_association_receipt_number', columns: ['organization_id', 'year', 'sequence'])]
class Receipt
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Organization $organization;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $year;

    #[ORM\Column]
    private int $sequence;

    #[ORM\Column(length: 16, enumType: ReceiptKind::class)]
    private ReceiptKind $kind;

    #[ORM\ManyToOne(targetEntity: Member::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?Member $member;

    #[ORM\ManyToOne(targetEntity: Contact::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?Contact $contact;

    #[ORM\Column]
    private int $total;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private DateTimeImmutable $issuedOn;

    #[ORM\Column(length: 191)]
    private string $issuedBy;

    #[ORM\Column(type: Types::TEXT)]
    private string $body;

    #[ORM\Column(length: 64)]
    private string $checksum;

    #[ORM\Column(length: 32)]
    private string $templateVersion;

    #[ORM\Column(length: 32)]
    private string $rulebookVersion;

    /**
     * @var array<string, string|null>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $exemption;

    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Receipt $replaces = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $cancelledOn = null;

    #[ORM\Column(length: 191, nullable: true)]
    private ?string $cancelReason = null;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    /**
     * @param array<string, string|null> $exemption
     */
    public function __construct(
        Organization $organization,
        int $year,
        int $sequence,
        ReceiptKind $kind,
        ?Member $member,
        ?Contact $contact,
        int $total,
        DateTimeImmutable $issuedOn,
        string $issuedBy,
        string $body,
        string $templateVersion,
        string $rulebookVersion,
        array $exemption,
        DateTimeImmutable $createdAt,
    ) {
        $this->organization = $organization;
        $this->year = $year;
        $this->sequence = $sequence;
        $this->kind = $kind;
        $this->member = $member;
        $this->contact = $contact;
        $this->total = $total;
        $this->issuedOn = $issuedOn->setTime(0, 0);
        $this->issuedBy = $issuedBy;
        $this->body = $body;
        $this->checksum = hash('sha256', $body);
        $this->templateVersion = $templateVersion;
        $this->rulebookVersion = $rulebookVersion;
        $this->exemption = $exemption;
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

    public function getSequence(): int
    {
        return $this->sequence;
    }

    public function getNumber(): string
    {
        return sprintf('%d/%04d', $this->year, $this->sequence);
    }

    public function getKind(): ReceiptKind
    {
        return $this->kind;
    }

    public function getMember(): ?Member
    {
        return $this->member;
    }

    public function getContact(): ?Contact
    {
        return $this->contact;
    }

    public function donorName(): string
    {
        return $this->member?->getDisplayName() ?? $this->contact?->getName() ?? '';
    }

    public function getTotal(): int
    {
        return $this->total;
    }

    public function getIssuedOn(): DateTimeImmutable
    {
        return $this->issuedOn;
    }

    public function getIssuedBy(): string
    {
        return $this->issuedBy;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function getChecksum(): string
    {
        return $this->checksum;
    }

    public function restoreChecksum(string $checksum): void
    {
        $this->checksum = $checksum;
    }

    public function getTemplateVersion(): string
    {
        return $this->templateVersion;
    }

    public function getRulebookVersion(): string
    {
        return $this->rulebookVersion;
    }

    /**
     * @return array<string, string|null>
     */
    public function getExemption(): array
    {
        return $this->exemption;
    }

    public function getReplaces(): ?Receipt
    {
        return $this->replaces;
    }

    public function setReplaces(?Receipt $replaces): void
    {
        $this->replaces = $replaces;
    }

    public function getCancelledOn(): ?DateTimeImmutable
    {
        return $this->cancelledOn;
    }

    public function getCancelReason(): ?string
    {
        return $this->cancelReason;
    }

    public function isCancelled(): bool
    {
        return $this->cancelledOn !== null;
    }

    public function cancel(DateTimeImmutable $on, string $reason): void
    {
        $this->cancelledOn = $on->setTime(0, 0);
        $this->cancelReason = $reason;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
