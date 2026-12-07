<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\OrganizationRepository;

#[ORM\Entity(repositoryClass: OrganizationRepository::class)]
#[ORM\Table(name: 'plg_association_organization')]
#[ORM\UniqueConstraint(name: 'uniq_association_organization_scope', columns: ['scope_id'])]
class Organization
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $scopeId;

    #[ORM\Column(length: 191)]
    private string $name = '';

    #[ORM\Column(length: 191, nullable: true)]
    private ?string $seat = null;

    #[ORM\Column(length: 191, nullable: true)]
    private ?string $registerCourt = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $registerNumber = null;

    #[ORM\Column(length: 8, options: ['default' => ''])]
    private string $jurisdiction = '';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $privacyContact = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $dataProtectionOfficer = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $recipients = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $technicalMeasures = null;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    private ?int $formerRetentionYears = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $noticeAddendum = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $virtualEnabledOn = null;

    #[ORM\Column(length: 191, nullable: true)]
    private ?string $virtualEnabledBy = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $boardVirtualEnabledOn = null;

    #[ORM\Column(length: 191, nullable: true)]
    private ?string $boardVirtualEnabledBy = null;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    public function __construct(?string $scopeId, DateTimeImmutable $createdAt)
    {
        $this->scopeId = $scopeId;
        $this->createdAt = $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getScopeId(): ?string
    {
        return $this->scopeId;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getSeat(): ?string
    {
        return $this->seat;
    }

    public function setSeat(?string $seat): void
    {
        $this->seat = $seat;
    }

    public function getRegisterCourt(): ?string
    {
        return $this->registerCourt;
    }

    public function setRegisterCourt(?string $registerCourt): void
    {
        $this->registerCourt = $registerCourt;
    }

    public function getRegisterNumber(): ?string
    {
        return $this->registerNumber;
    }

    public function setRegisterNumber(?string $registerNumber): void
    {
        $this->registerNumber = $registerNumber;
    }

    public function isRegistered(): bool
    {
        return $this->registerNumber !== null && $this->registerNumber !== '';
    }

    public function getJurisdiction(): string
    {
        return $this->jurisdiction;
    }

    public function setJurisdiction(string $jurisdiction): void
    {
        $this->jurisdiction = $jurisdiction;
    }

    public function getPrivacyContact(): ?string
    {
        return $this->privacyContact;
    }

    public function setPrivacyContact(?string $privacyContact): void
    {
        $this->privacyContact = $privacyContact;
    }

    public function getDataProtectionOfficer(): ?string
    {
        return $this->dataProtectionOfficer;
    }

    public function setDataProtectionOfficer(?string $dataProtectionOfficer): void
    {
        $this->dataProtectionOfficer = $dataProtectionOfficer;
    }

    public function getRecipients(): ?string
    {
        return $this->recipients;
    }

    public function setRecipients(?string $recipients): void
    {
        $this->recipients = $recipients;
    }

    public function getTechnicalMeasures(): ?string
    {
        return $this->technicalMeasures;
    }

    public function setTechnicalMeasures(?string $technicalMeasures): void
    {
        $this->technicalMeasures = $technicalMeasures;
    }

    public function getFormerRetentionYears(): ?int
    {
        return $this->formerRetentionYears;
    }

    public function setFormerRetentionYears(?int $formerRetentionYears): void
    {
        $this->formerRetentionYears = $formerRetentionYears;
    }

    public function getNoticeAddendum(): ?string
    {
        return $this->noticeAddendum;
    }

    public function setNoticeAddendum(?string $noticeAddendum): void
    {
        $this->noticeAddendum = $noticeAddendum;
    }

    public function getVirtualEnabledOn(): ?DateTimeImmutable
    {
        return $this->virtualEnabledOn;
    }

    public function setVirtualEnabledOn(?DateTimeImmutable $virtualEnabledOn): void
    {
        $this->virtualEnabledOn = $virtualEnabledOn;
    }

    public function getVirtualEnabledBy(): ?string
    {
        return $this->virtualEnabledBy;
    }

    public function setVirtualEnabledBy(?string $virtualEnabledBy): void
    {
        $this->virtualEnabledBy = $virtualEnabledBy;
    }

    public function getBoardVirtualEnabledOn(): ?DateTimeImmutable
    {
        return $this->boardVirtualEnabledOn;
    }

    public function setBoardVirtualEnabledOn(?DateTimeImmutable $boardVirtualEnabledOn): void
    {
        $this->boardVirtualEnabledOn = $boardVirtualEnabledOn;
    }

    public function getBoardVirtualEnabledBy(): ?string
    {
        return $this->boardVirtualEnabledBy;
    }

    public function setBoardVirtualEnabledBy(?string $boardVirtualEnabledBy): void
    {
        $this->boardVirtualEnabledBy = $boardVirtualEnabledBy;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
