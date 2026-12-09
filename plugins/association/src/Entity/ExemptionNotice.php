<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\ExemptionNoticeRepository;

#[ORM\Entity(repositoryClass: ExemptionNoticeRepository::class)]
#[ORM\Table(name: 'plg_association_exemption_notice')]
class ExemptionNotice
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Organization $organization;

    #[ORM\Column(length: 16, enumType: ExemptionKind::class)]
    private ExemptionKind $kind = ExemptionKind::Notice;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private DateTimeImmutable $issuedOn;

    #[ORM\Column(length: 191)]
    private string $taxOffice = '';

    #[ORM\Column(length: 64)]
    private string $taxNumber = '';

    #[ORM\Column(length: 191, nullable: true)]
    private ?string $assessmentPeriod = null;

    #[ORM\Column(type: Types::TEXT)]
    private string $purposes = '';

    #[ORM\Column(length: 191, nullable: true)]
    private ?string $correctionReason = null;

    #[ORM\Column(length: 191)]
    private string $recordedBy = '';

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    public function __construct(Organization $organization, DateTimeImmutable $issuedOn, DateTimeImmutable $createdAt)
    {
        $this->organization = $organization;
        $this->issuedOn = $issuedOn->setTime(0, 0);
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

    public function getKind(): ExemptionKind
    {
        return $this->kind;
    }

    public function setKind(ExemptionKind $kind): void
    {
        $this->kind = $kind;
    }

    public function getIssuedOn(): DateTimeImmutable
    {
        return $this->issuedOn;
    }

    public function setIssuedOn(DateTimeImmutable $issuedOn): void
    {
        $this->issuedOn = $issuedOn->setTime(0, 0);
    }

    public function getTaxOffice(): string
    {
        return $this->taxOffice;
    }

    public function setTaxOffice(string $taxOffice): void
    {
        $this->taxOffice = $taxOffice;
    }

    public function getTaxNumber(): string
    {
        return $this->taxNumber;
    }

    public function setTaxNumber(string $taxNumber): void
    {
        $this->taxNumber = $taxNumber;
    }

    public function getAssessmentPeriod(): ?string
    {
        return $this->assessmentPeriod;
    }

    public function setAssessmentPeriod(?string $assessmentPeriod): void
    {
        $this->assessmentPeriod = $assessmentPeriod;
    }

    public function getPurposes(): string
    {
        return $this->purposes;
    }

    public function setPurposes(string $purposes): void
    {
        $this->purposes = $purposes;
    }

    public function getCorrectionReason(): ?string
    {
        return $this->correctionReason;
    }

    public function setCorrectionReason(?string $correctionReason): void
    {
        $this->correctionReason = $correctionReason;
    }

    public function getRecordedBy(): string
    {
        return $this->recordedBy;
    }

    public function setRecordedBy(string $recordedBy): void
    {
        $this->recordedBy = $recordedBy;
    }

    /**
     * @return array<string, string|null>
     */
    public function snapshot(): array
    {
        return [
            'kind' => $this->kind->value,
            'issued_on' => $this->issuedOn->format('Y-m-d'),
            'tax_office' => $this->taxOffice,
            'tax_number' => $this->taxNumber,
            'assessment_period' => $this->assessmentPeriod,
            'purposes' => $this->purposes,
        ];
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
