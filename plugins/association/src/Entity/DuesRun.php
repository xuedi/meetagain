<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\DuesRunRepository;

#[ORM\Entity(repositoryClass: DuesRunRepository::class)]
#[ORM\Table(name: 'plg_association_dues_run')]
#[ORM\UniqueConstraint(name: 'uniq_association_dues_run_period', columns: ['schedule_id', 'period_start'])]
class DuesRun
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Organization $organization;

    #[ORM\ManyToOne(targetEntity: DuesSchedule::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private DuesSchedule $schedule;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private DateTimeImmutable $periodStart;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private DateTimeImmutable $periodEnd;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private DateTimeImmutable $dueOn;

    /**
     * @var array<string, string> member number => reason
     */
    #[ORM\Column(type: Types::JSON)]
    private array $exclusions = [];

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $issuedAt = null;

    #[ORM\Column(length: 191, nullable: true)]
    private ?string $issuedBy = null;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    public function __construct(
        DuesSchedule $schedule,
        DateTimeImmutable $periodStart,
        DateTimeImmutable $periodEnd,
        DateTimeImmutable $dueOn,
        DateTimeImmutable $createdAt,
    ) {
        $this->organization = $schedule->getOrganization();
        $this->schedule = $schedule;
        $this->periodStart = $periodStart->setTime(0, 0);
        $this->periodEnd = $periodEnd->setTime(0, 0);
        $this->dueOn = $dueOn->setTime(0, 0);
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

    public function getSchedule(): DuesSchedule
    {
        return $this->schedule;
    }

    public function getPeriodStart(): DateTimeImmutable
    {
        return $this->periodStart;
    }

    public function getPeriodEnd(): DateTimeImmutable
    {
        return $this->periodEnd;
    }

    public function getDueOn(): DateTimeImmutable
    {
        return $this->dueOn;
    }

    public function setDueOn(DateTimeImmutable $dueOn): void
    {
        $this->dueOn = $dueOn->setTime(0, 0);
    }

    /**
     * @return array<string, string>
     */
    public function getExclusions(): array
    {
        return $this->exclusions;
    }

    public function exclusionOf(int $memberNumber): ?string
    {
        return $this->exclusions[(string) $memberNumber] ?? null;
    }

    public function exclude(int $memberNumber, string $reason): void
    {
        $this->exclusions[(string) $memberNumber] = $reason;
    }

    public function include(int $memberNumber): void
    {
        unset($this->exclusions[(string) $memberNumber]);
    }

    public function getIssuedAt(): ?DateTimeImmutable
    {
        return $this->issuedAt;
    }

    public function getIssuedBy(): ?string
    {
        return $this->issuedBy;
    }

    public function isIssued(): bool
    {
        return $this->issuedAt !== null;
    }

    public function markIssued(DateTimeImmutable $issuedAt, string $issuedBy): void
    {
        $this->issuedAt = $issuedAt;
        $this->issuedBy = $issuedBy;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
