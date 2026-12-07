<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'plg_association_assent')]
#[ORM\UniqueConstraint(name: 'uniq_association_assent_voter', columns: ['resolution_id', 'voter_id'])]
class Assent
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Resolution::class, inversedBy: 'assents')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Resolution $resolution;

    #[ORM\ManyToOne(targetEntity: Elector::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Elector $voter;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private DateTimeImmutable $receivedOn;

    #[ORM\Column]
    private DateTimeImmutable $recordedAt;

    public function __construct(Resolution $resolution, Elector $voter, DateTimeImmutable $receivedOn, DateTimeImmutable $recordedAt)
    {
        $this->resolution = $resolution;
        $this->voter = $voter;
        $this->receivedOn = $receivedOn->setTime(0, 0);
        $this->recordedAt = $recordedAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getResolution(): Resolution
    {
        return $this->resolution;
    }

    public function getVoter(): Elector
    {
        return $this->voter;
    }

    public function getReceivedOn(): DateTimeImmutable
    {
        return $this->receivedOn;
    }

    public function getRecordedAt(): DateTimeImmutable
    {
        return $this->recordedAt;
    }
}
