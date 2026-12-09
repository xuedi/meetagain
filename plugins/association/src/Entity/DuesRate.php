<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'plg_association_dues_rate')]
class DuesRate
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: DuesSchedule::class, inversedBy: 'rates')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private DuesSchedule $schedule;

    #[ORM\ManyToOne(targetEntity: MembershipType::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private MembershipType $membershipType;

    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $ageFrom = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $ageTo = null;

    #[ORM\Column]
    private int $amount = 0;

    #[ORM\Column(options: ['default' => 0])]
    private int $position = 0;

    public function __construct(DuesSchedule $schedule, MembershipType $membershipType)
    {
        $this->schedule = $schedule;
        $this->membershipType = $membershipType;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSchedule(): DuesSchedule
    {
        return $this->schedule;
    }

    public function getMembershipType(): MembershipType
    {
        return $this->membershipType;
    }

    public function setMembershipType(MembershipType $membershipType): void
    {
        $this->membershipType = $membershipType;
    }

    public function getAgeFrom(): ?int
    {
        return $this->ageFrom;
    }

    public function setAgeFrom(?int $ageFrom): void
    {
        $this->ageFrom = $ageFrom;
    }

    public function getAgeTo(): ?int
    {
        return $this->ageTo;
    }

    public function setAgeTo(?int $ageTo): void
    {
        $this->ageTo = $ageTo;
    }

    public function isAgeBracketed(): bool
    {
        return $this->ageFrom !== null || $this->ageTo !== null;
    }

    public function covers(?int $age): bool
    {
        if (!$this->isAgeBracketed()) {
            return true;
        }
        if ($age === null) {
            return false;
        }

        return ($this->ageFrom === null || $age >= $this->ageFrom) && ($this->ageTo === null || $age <= $this->ageTo);
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function setAmount(int $amount): void
    {
        $this->amount = $amount;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): void
    {
        $this->position = $position;
    }
}
