<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\ReportRepository;

#[ORM\Entity(repositoryClass: ReportRepository::class)]
#[ORM\Table(name: 'plg_association_report')]
class Report
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Organization $organization;

    #[ORM\Column(length: 16, enumType: ReportKind::class)]
    private ReportKind $kind;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private DateTimeImmutable $rangeStart;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private DateTimeImmutable $rangeEnd;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $body = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $checksum = null;

    #[ORM\Column(length: 191, nullable: true)]
    private ?string $bylawsVersion = null;

    #[ORM\Column(length: 32, nullable: true)]
    private ?string $rulebookVersion = null;

    #[ORM\Column(length: 191, nullable: true)]
    private ?string $issuedBy = null;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $issuedAt = null;

    #[ORM\ManyToOne(targetEntity: Assembly::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Assembly $assembly = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $auditedOn = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $scope = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $findings = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $objections = false;

    #[ORM\Column(nullable: true)]
    private ?bool $recommendsDischarge = null;

    #[ORM\Column(length: 191)]
    private string $draftedBy;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    public function __construct(
        Organization $organization,
        ReportKind $kind,
        DateTimeImmutable $rangeStart,
        DateTimeImmutable $rangeEnd,
        string $draftedBy,
        DateTimeImmutable $createdAt,
    ) {
        $this->organization = $organization;
        $this->kind = $kind;
        $this->rangeStart = $rangeStart->setTime(0, 0);
        $this->rangeEnd = $rangeEnd->setTime(0, 0);
        $this->draftedBy = $draftedBy;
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

    public function getKind(): ReportKind
    {
        return $this->kind;
    }

    public function getRangeStart(): DateTimeImmutable
    {
        return $this->rangeStart;
    }

    public function getRangeEnd(): DateTimeImmutable
    {
        return $this->rangeEnd;
    }

    public function setRange(DateTimeImmutable $rangeStart, DateTimeImmutable $rangeEnd): void
    {
        $this->rangeStart = $rangeStart->setTime(0, 0);
        $this->rangeEnd = $rangeEnd->setTime(0, 0);
    }

    public function getBody(): ?string
    {
        return $this->body;
    }

    public function getChecksum(): ?string
    {
        return $this->checksum;
    }

    public function isFrozen(): bool
    {
        return $this->body !== null;
    }

    public function freeze(string $body, string $checksum, ?string $bylawsVersion, string $rulebookVersion, string $issuedBy, DateTimeImmutable $issuedAt): void
    {
        $this->body = $body;
        $this->checksum = $checksum;
        $this->bylawsVersion = $bylawsVersion;
        $this->rulebookVersion = $rulebookVersion;
        $this->issuedBy = $issuedBy;
        $this->issuedAt = $issuedAt;
    }

    public function replaceBody(string $body, string $checksum): void
    {
        $this->body = $body;
        $this->checksum = $checksum;
    }

    public function getBylawsVersion(): ?string
    {
        return $this->bylawsVersion;
    }

    public function getRulebookVersion(): ?string
    {
        return $this->rulebookVersion;
    }

    public function getIssuedBy(): ?string
    {
        return $this->issuedBy;
    }

    public function getIssuedAt(): ?DateTimeImmutable
    {
        return $this->issuedAt;
    }

    public function getAssembly(): ?Assembly
    {
        return $this->assembly;
    }

    public function setAssembly(?Assembly $assembly): void
    {
        $this->assembly = $assembly;
    }

    public function getAuditedOn(): ?DateTimeImmutable
    {
        return $this->auditedOn;
    }

    public function setAuditedOn(?DateTimeImmutable $auditedOn): void
    {
        $this->auditedOn = $auditedOn?->setTime(0, 0);
    }

    public function getScope(): ?string
    {
        return $this->scope;
    }

    public function setScope(?string $scope): void
    {
        $this->scope = $scope;
    }

    public function getFindings(): ?string
    {
        return $this->findings;
    }

    public function setFindings(?string $findings): void
    {
        $this->findings = $findings;
    }

    public function hasObjections(): bool
    {
        return $this->objections;
    }

    public function setObjections(bool $objections): void
    {
        $this->objections = $objections;
    }

    public function getRecommendsDischarge(): ?bool
    {
        return $this->recommendsDischarge;
    }

    public function setRecommendsDischarge(?bool $recommendsDischarge): void
    {
        $this->recommendsDischarge = $recommendsDischarge;
    }

    public function getDraftedBy(): string
    {
        return $this->draftedBy;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
