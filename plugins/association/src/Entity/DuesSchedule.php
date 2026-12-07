<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\DuesScheduleRepository;
use SortDirection;

#[ORM\Entity(repositoryClass: DuesScheduleRepository::class)]
#[ORM\Table(name: 'plg_association_dues_schedule')]
class DuesSchedule
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Organization $organization;

    #[ORM\Column(length: 191)]
    private string $label = '';

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private DateTimeImmutable $validFrom;

    #[ORM\Column(length: 16, enumType: BillingPeriod::class)]
    private BillingPeriod $period = BillingPeriod::Yearly;

    #[ORM\Column(length: 16, enumType: ProRata::class)]
    private ProRata $proRata = ProRata::None;

    #[ORM\Column(length: 16, enumType: AgeReference::class)]
    private AgeReference $ageReference = AgeReference::PeriodStart;

    #[ORM\Column(options: ['default' => 0])]
    private int $admissionFee = 0;

    #[ORM\ManyToOne(targetEntity: Resolution::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Resolution $resolution = null;

    /**
     * @var Collection<int, DuesRate>
     */
    #[ORM\OneToMany(targetEntity: DuesRate::class, mappedBy: 'schedule', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => SortDirection::Ascending, 'id' => SortDirection::Ascending])]
    private Collection $rates;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    public function __construct(Organization $organization, DateTimeImmutable $validFrom, DateTimeImmutable $createdAt)
    {
        $this->organization = $organization;
        $this->validFrom = $validFrom->setTime(0, 0);
        $this->createdAt = $createdAt;
        $this->rates = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOrganization(): Organization
    {
        return $this->organization;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function setLabel(string $label): void
    {
        $this->label = $label;
    }

    public function getValidFrom(): DateTimeImmutable
    {
        return $this->validFrom;
    }

    public function setValidFrom(DateTimeImmutable $validFrom): void
    {
        $this->validFrom = $validFrom->setTime(0, 0);
    }

    public function getPeriod(): BillingPeriod
    {
        return $this->period;
    }

    public function setPeriod(BillingPeriod $period): void
    {
        $this->period = $period;
    }

    public function getProRata(): ProRata
    {
        return $this->proRata;
    }

    public function setProRata(ProRata $proRata): void
    {
        $this->proRata = $proRata;
    }

    public function getAgeReference(): AgeReference
    {
        return $this->ageReference;
    }

    public function setAgeReference(AgeReference $ageReference): void
    {
        $this->ageReference = $ageReference;
    }

    public function getAdmissionFee(): int
    {
        return $this->admissionFee;
    }

    public function setAdmissionFee(int $admissionFee): void
    {
        $this->admissionFee = $admissionFee;
    }

    public function getResolution(): ?Resolution
    {
        return $this->resolution;
    }

    public function setResolution(?Resolution $resolution): void
    {
        $this->resolution = $resolution;
    }

    /**
     * @return list<DuesRate>
     */
    public function getRates(): array
    {
        return array_values($this->rates->toArray());
    }

    public function addRate(DuesRate $rate): void
    {
        if (!$this->rates->contains($rate)) {
            $this->rates->add($rate);
        }
    }

    public function removeRate(DuesRate $rate): void
    {
        $this->rates->removeElement($rate);
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
