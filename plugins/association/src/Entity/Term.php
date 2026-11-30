<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\TermRepository;

#[ORM\Entity(repositoryClass: TermRepository::class)]
#[ORM\Table(name: 'plg_association_term')]
class Term
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Office::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Office $office;

    #[ORM\ManyToOne(targetEntity: Member::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Member $member;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private DateTimeImmutable $startsOn;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $plannedEndOn = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $endedOn = null;

    #[ORM\Column(length: 16, nullable: true, enumType: TermEndReason::class)]
    private ?TermEndReason $endReason = null;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    public function __construct(Office $office, Member $member, DateTimeImmutable $startsOn, DateTimeImmutable $createdAt)
    {
        $this->office = $office;
        $this->member = $member;
        $this->startsOn = $startsOn->setTime(0, 0);
        $this->createdAt = $createdAt;
    }

    public function end(DateTimeImmutable $endedOn, TermEndReason $reason): void
    {
        $this->endedOn = $endedOn->setTime(0, 0);
        $this->endReason = $reason;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOffice(): Office
    {
        return $this->office;
    }

    public function getMember(): Member
    {
        return $this->member;
    }

    public function setMember(Member $member): void
    {
        $this->member = $member;
    }

    public function getStartsOn(): DateTimeImmutable
    {
        return $this->startsOn;
    }

    public function setStartsOn(DateTimeImmutable $startsOn): void
    {
        $this->startsOn = $startsOn->setTime(0, 0);
    }

    public function getPlannedEndOn(): ?DateTimeImmutable
    {
        return $this->plannedEndOn;
    }

    public function setPlannedEndOn(?DateTimeImmutable $plannedEndOn): void
    {
        $this->plannedEndOn = $plannedEndOn?->setTime(0, 0);
    }

    public function getEndedOn(): ?DateTimeImmutable
    {
        return $this->endedOn;
    }

    public function getEndReason(): ?TermEndReason
    {
        return $this->endReason;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
