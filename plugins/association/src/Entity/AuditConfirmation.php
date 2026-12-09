<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\AuditConfirmationRepository;

#[ORM\Entity(repositoryClass: AuditConfirmationRepository::class)]
#[ORM\Table(name: 'plg_association_audit_confirmation')]
#[ORM\UniqueConstraint(name: 'uniq_association_audit_confirmation', columns: ['report_id', 'member_id'])]
class AuditConfirmation
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Report::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Report $report;

    #[ORM\ManyToOne(targetEntity: Member::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Member $member;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private DateTimeImmutable $confirmedOn;

    #[ORM\Column]
    private bool $online;

    #[ORM\Column(length: 191)]
    private string $recordedBy;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    public function __construct(Report $report, Member $member, DateTimeImmutable $confirmedOn, bool $online, string $recordedBy, DateTimeImmutable $createdAt)
    {
        $this->report = $report;
        $this->member = $member;
        $this->confirmedOn = $confirmedOn->setTime(0, 0);
        $this->online = $online;
        $this->recordedBy = $recordedBy;
        $this->createdAt = $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getReport(): Report
    {
        return $this->report;
    }

    public function getMember(): Member
    {
        return $this->member;
    }

    public function getConfirmedOn(): DateTimeImmutable
    {
        return $this->confirmedOn;
    }

    public function isOnline(): bool
    {
        return $this->online;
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
