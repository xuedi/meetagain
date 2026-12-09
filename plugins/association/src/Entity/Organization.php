<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\OrganizationRepository;
use Plugin\Association\Sepa\Scheme;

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

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $postalAddress = null;

    #[ORM\Column(length: 3, options: ['default' => 'EUR'])]
    private string $currency = 'EUR';

    #[ORM\Embedded(class: Creditor::class, columnPrefix: false)]
    private Creditor $creditor;

    #[ORM\Column(length: 12, options: ['default' => 'M'])]
    private string $referencePrefix = 'M';

    #[ORM\Column(type: Types::SMALLINT, options: ['default' => Scheme::PRE_NOTIFICATION_DAYS])]
    private int $preNotificationDays = Scheme::PRE_NOTIFICATION_DAYS;

    #[ORM\Column(options: ['default' => false])]
    private bool $onlineMandates = false;

    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 3])]
    private int $dunningLevels = 3;

    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 14])]
    private int $dunningDays = 14;

    /**
     * @var list<int>|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $dunningFees = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $machineReceiptsNotifiedOn = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $booksClosedThrough = null;

    #[ORM\Embedded(class: Datev::class, columnPrefix: false)]
    private Datev $datev;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    public function __construct(?string $scopeId, DateTimeImmutable $createdAt)
    {
        $this->scopeId = $scopeId;
        $this->createdAt = $createdAt;
        $this->creditor = new Creditor();
        $this->datev = new Datev();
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

    public function getPostalAddress(): ?string
    {
        return $this->postalAddress;
    }

    public function setPostalAddress(?string $postalAddress): void
    {
        $this->postalAddress = $postalAddress;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function setCurrency(string $currency): void
    {
        $this->currency = strtoupper($currency);
    }

    public function getCreditorId(): ?string
    {
        return $this->creditor->getIdentifier();
    }

    public function setCreditorId(?string $creditorId): void
    {
        $this->creditor->setIdentifier($creditorId);
    }

    public function getCreditorName(): ?string
    {
        return $this->creditor->getName();
    }

    public function setCreditorName(?string $creditorName): void
    {
        $this->creditor->setName($creditorName);
    }

    public function getIban(): ?string
    {
        return $this->creditor->getIban();
    }

    public function setIban(?string $iban): void
    {
        $this->creditor->setIban($iban);
    }

    public function getBic(): ?string
    {
        return $this->creditor->getBic();
    }

    public function setBic(?string $bic): void
    {
        $this->creditor->setBic($bic);
    }

    public function getReferencePrefix(): string
    {
        return $this->referencePrefix;
    }

    public function setReferencePrefix(string $referencePrefix): void
    {
        $this->referencePrefix = $referencePrefix;
    }

    public function getPreNotificationDays(): int
    {
        return $this->preNotificationDays;
    }

    public function setPreNotificationDays(int $preNotificationDays): void
    {
        $this->preNotificationDays = $preNotificationDays;
    }

    public function isOnlineMandates(): bool
    {
        return $this->onlineMandates;
    }

    public function setOnlineMandates(bool $onlineMandates): void
    {
        $this->onlineMandates = $onlineMandates;
    }

    public function getDunningLevels(): int
    {
        return $this->dunningLevels;
    }

    public function setDunningLevels(int $dunningLevels): void
    {
        $this->dunningLevels = $dunningLevels;
    }

    public function getDunningDays(): int
    {
        return $this->dunningDays;
    }

    public function setDunningDays(int $dunningDays): void
    {
        $this->dunningDays = $dunningDays;
    }

    /**
     * @return list<int>
     */
    public function getDunningFees(): array
    {
        return $this->dunningFees ?? [];
    }

    /**
     * @param list<int> $dunningFees
     */
    public function setDunningFees(array $dunningFees): void
    {
        $this->dunningFees = $dunningFees === [] ? null : $dunningFees;
    }

    public function dunningFeeFor(int $level): int
    {
        return $this->getDunningFees()[$level - 1] ?? 0;
    }

    public function getMachineReceiptsNotifiedOn(): ?DateTimeImmutable
    {
        return $this->machineReceiptsNotifiedOn;
    }

    public function setMachineReceiptsNotifiedOn(?DateTimeImmutable $machineReceiptsNotifiedOn): void
    {
        $this->machineReceiptsNotifiedOn = $machineReceiptsNotifiedOn;
    }

    public function collectsDebits(): bool
    {
        return $this->currency === Scheme::CURRENCY && $this->creditor->isComplete();
    }

    public function getBooksClosedThrough(): ?DateTimeImmutable
    {
        return $this->booksClosedThrough;
    }

    public function setBooksClosedThrough(?DateTimeImmutable $booksClosedThrough): void
    {
        $this->booksClosedThrough = $booksClosedThrough?->setTime(0, 0);
    }

    public function isBooksClosedOn(DateTimeImmutable $day): bool
    {
        return $this->booksClosedThrough !== null && $day->setTime(0, 0) <= $this->booksClosedThrough;
    }

    public function getDatevConsultant(): ?int
    {
        return $this->datev->getConsultant();
    }

    public function setDatevConsultant(?int $datevConsultant): void
    {
        $this->datev->setConsultant($datevConsultant);
    }

    public function getDatevClient(): ?int
    {
        return $this->datev->getClient();
    }

    public function setDatevClient(?int $datevClient): void
    {
        $this->datev->setClient($datevClient);
    }

    public function getDatevAccountLength(): int
    {
        return $this->datev->getAccountLength();
    }

    public function setDatevAccountLength(int $datevAccountLength): void
    {
        $this->datev->setAccountLength($datevAccountLength);
    }
}
