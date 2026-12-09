<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\MandateRepository;

#[ORM\Entity(repositoryClass: MandateRepository::class)]
#[ORM\Table(name: 'plg_association_mandate')]
#[ORM\UniqueConstraint(name: 'uniq_association_mandate_reference', columns: ['organization_id', 'reference'])]
class Mandate
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Organization $organization;

    #[ORM\ManyToOne(targetEntity: Member::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Member $payer;

    #[ORM\Column(length: 35)]
    private string $reference;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private DateTimeImmutable $signedOn;

    #[ORM\Column(length: 70)]
    private string $holder = '';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $iban = null;

    #[ORM\Column(length: 11, nullable: true)]
    private ?string $bic = null;

    #[ORM\Column(length: 8, enumType: MandateChannel::class)]
    private MandateChannel $channel;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $firstUsedOn = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $lastUsedOn = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $revokedOn = null;

    #[ORM\Column(length: 191, nullable: true)]
    private ?string $revokeReason = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $unusableOn = null;

    #[ORM\Column(length: 4, nullable: true)]
    private ?string $unusableReason = null;

    #[ORM\ManyToOne(targetEntity: RegisterImport::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?RegisterImport $registerImport = null;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    public function __construct(Member $payer, string $reference, DateTimeImmutable $signedOn, MandateChannel $channel, DateTimeImmutable $createdAt)
    {
        $this->organization = $payer->getOrganization();
        $this->payer = $payer;
        $this->reference = $reference;
        $this->signedOn = $signedOn->setTime(0, 0);
        $this->channel = $channel;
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

    public function getPayer(): Member
    {
        return $this->payer;
    }

    public function getReference(): string
    {
        return $this->reference;
    }

    public function setReference(string $reference): void
    {
        $this->reference = $reference;
    }

    public function getSignedOn(): DateTimeImmutable
    {
        return $this->signedOn;
    }

    public function setSignedOn(DateTimeImmutable $signedOn): void
    {
        $this->signedOn = $signedOn->setTime(0, 0);
    }

    public function getHolder(): string
    {
        return $this->holder;
    }

    public function setHolder(string $holder): void
    {
        $this->holder = $holder;
    }

    public function getEncryptedIban(): ?string
    {
        return $this->iban;
    }

    public function setEncryptedIban(?string $iban): void
    {
        $this->iban = $iban;
    }

    public function getBic(): ?string
    {
        return $this->bic;
    }

    public function setBic(?string $bic): void
    {
        $this->bic = $bic;
    }

    public function getChannel(): MandateChannel
    {
        return $this->channel;
    }

    public function getFirstUsedOn(): ?DateTimeImmutable
    {
        return $this->firstUsedOn;
    }

    public function getLastUsedOn(): ?DateTimeImmutable
    {
        return $this->lastUsedOn;
    }

    public function isUsed(): bool
    {
        return $this->firstUsedOn !== null;
    }

    public function markUsed(DateTimeImmutable $on): void
    {
        $this->firstUsedOn ??= $on->setTime(0, 0);
        $this->lastUsedOn = $on->setTime(0, 0);
    }

    public function restoreUse(?DateTimeImmutable $firstUsedOn, ?DateTimeImmutable $lastUsedOn): void
    {
        $this->firstUsedOn = $firstUsedOn?->setTime(0, 0);
        $this->lastUsedOn = $lastUsedOn?->setTime(0, 0);
    }

    public function getRevokedOn(): ?DateTimeImmutable
    {
        return $this->revokedOn;
    }

    public function getRevokeReason(): ?string
    {
        return $this->revokeReason;
    }

    public function revoke(DateTimeImmutable $on, string $reason): void
    {
        $this->revokedOn = $on->setTime(0, 0);
        $this->revokeReason = $reason;
    }

    public function getUnusableOn(): ?DateTimeImmutable
    {
        return $this->unusableOn;
    }

    public function getUnusableReason(): ?string
    {
        return $this->unusableReason;
    }

    public function markUnusable(DateTimeImmutable $on, string $reason): void
    {
        $this->unusableOn ??= $on->setTime(0, 0);
        $this->unusableReason ??= $reason;
    }

    public function getRegisterImport(): ?RegisterImport
    {
        return $this->registerImport;
    }

    public function setRegisterImport(?RegisterImport $registerImport): void
    {
        $this->registerImport = $registerImport;
    }

    public function forgetAccount(): void
    {
        $this->holder = '';
        $this->iban = null;
        $this->bic = null;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
