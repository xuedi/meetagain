<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Books\FiscalYear;
use Plugin\Association\Repository\ReserveMovementRepository;

#[ORM\Entity(repositoryClass: ReserveMovementRepository::class)]
#[ORM\Table(name: 'plg_association_reserve_movement')]
class ReserveMovement
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Reserve::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Reserve $reserve;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private DateTimeImmutable $fiscalYearStart;

    #[ORM\Column]
    private int $amount;

    #[ORM\ManyToOne(targetEntity: Resolution::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Resolution $resolution = null;

    #[ORM\Column(length: 191, nullable: true)]
    private ?string $note = null;

    #[ORM\Column(length: 191)]
    private string $recordedBy;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    public function __construct(Reserve $reserve, DateTimeImmutable $fiscalYearStart, int $amount, string $recordedBy, DateTimeImmutable $createdAt)
    {
        $this->reserve = $reserve;
        $this->fiscalYearStart = $fiscalYearStart->setTime(0, 0);
        $this->amount = $amount;
        $this->recordedBy = $recordedBy;
        $this->createdAt = $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getReserve(): Reserve
    {
        return $this->reserve;
    }

    public function getFiscalYearStart(): DateTimeImmutable
    {
        return $this->fiscalYearStart;
    }

    public function getFiscalYear(): FiscalYear
    {
        return new FiscalYear($this->fiscalYearStart, $this->fiscalYearStart->modify('+1 year')->modify('-1 day'));
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function getResolution(): ?Resolution
    {
        return $this->resolution;
    }

    public function setResolution(?Resolution $resolution): void
    {
        $this->resolution = $resolution;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): void
    {
        $this->note = $note === null ? null : mb_substr($note, 0, 191);
    }

    public function getRecordedBy(): string
    {
        return $this->recordedBy;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
