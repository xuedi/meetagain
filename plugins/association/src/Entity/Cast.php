<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use App\Entity\User;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\CastRepository;

#[ORM\Entity(repositoryClass: CastRepository::class)]
#[ORM\Table(name: 'plg_association_cast')]
#[ORM\UniqueConstraint(name: 'uniq_association_cast_voter', columns: ['resolution_id', 'voter_id'])]
class Cast
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Resolution::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Resolution $resolution;

    #[ORM\ManyToOne(targetEntity: Elector::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Elector $voter;

    #[ORM\Column(length: 8, nullable: true, enumType: Choice::class)]
    private ?Choice $choice;

    #[ORM\ManyToOne(targetEntity: Candidate::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?Candidate $candidate;

    #[ORM\Column]
    private int $weight;

    #[ORM\Column]
    private DateTimeImmutable $castAt;

    #[ORM\Column(length: 8, nullable: true, enumType: DeliveryChannel::class)]
    private ?DeliveryChannel $receivedVia = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $receivedOn = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $recordedBy = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $documentChecksum = null;

    public function __construct(Resolution $resolution, Elector $voter, ?Choice $choice, ?Candidate $candidate, int $weight, DateTimeImmutable $castAt)
    {
        $this->resolution = $resolution;
        $this->voter = $voter;
        $this->choice = $choice;
        $this->candidate = $candidate;
        $this->weight = $weight;
        $this->castAt = $castAt;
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

    public function getChoice(): ?Choice
    {
        return $this->choice;
    }

    public function getCandidate(): ?Candidate
    {
        return $this->candidate;
    }

    public function getWeight(): int
    {
        return $this->weight;
    }

    public function getCastAt(): DateTimeImmutable
    {
        return $this->castAt;
    }

    public function getReceivedVia(): ?DeliveryChannel
    {
        return $this->receivedVia;
    }

    public function getReceivedOn(): ?DateTimeImmutable
    {
        return $this->receivedOn;
    }

    public function getRecordedBy(): ?User
    {
        return $this->recordedBy;
    }

    public function getDocumentChecksum(): ?string
    {
        return $this->documentChecksum;
    }

    public function isRecorded(): bool
    {
        return $this->receivedVia !== null;
    }

    public function declare(?DeliveryChannel $receivedVia, ?DateTimeImmutable $receivedOn, ?User $recordedBy, ?string $documentChecksum): void
    {
        $this->receivedVia = $receivedVia;
        $this->receivedOn = $receivedOn?->setTime(0, 0);
        $this->recordedBy = $recordedBy;
        $this->documentChecksum = $documentChecksum;
    }

    public function change(?Choice $choice, ?Candidate $candidate, int $weight, DateTimeImmutable $castAt): void
    {
        $this->choice = $choice;
        $this->candidate = $candidate;
        $this->weight = $weight;
        $this->castAt = $castAt;
    }
}
