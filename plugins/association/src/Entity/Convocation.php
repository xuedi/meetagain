<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use App\Entity\User;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'plg_association_convocation')]
class Convocation
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne(targetEntity: Assembly::class, inversedBy: 'convocation')]
    #[ORM\JoinColumn(nullable: false, unique: true, onDelete: 'CASCADE')]
    private Assembly $assembly;

    #[ORM\Column(type: Types::TEXT)]
    private string $body;

    #[ORM\Column(length: 64)]
    private string $checksum;

    #[ORM\Column(length: 8)]
    private string $locale;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $meetingStartsAt;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $respondBy;

    #[ORM\Column(nullable: true)]
    private ?int $noticeDays;

    #[ORM\Column(length: 191, nullable: true)]
    private ?string $bylawsLabel;

    #[ORM\Column(length: 8)]
    private string $jurisdiction;

    #[ORM\Column(length: 32)]
    private string $rulebookVersion;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $dispatchedBy;

    #[ORM\Column(length: 191)]
    private string $dispatcherName;

    #[ORM\Column(length: 191, nullable: true)]
    private ?string $dispatcherOffice;

    #[ORM\Column]
    private DateTimeImmutable $dispatchedAt;

    public function __construct(
        Assembly $assembly,
        string $body,
        string $locale,
        ?DateTimeImmutable $meetingStartsAt,
        ?int $noticeDays,
        ?string $bylawsLabel,
        string $jurisdiction,
        string $rulebookVersion,
        ?User $dispatchedBy,
        string $dispatcherName,
        ?string $dispatcherOffice,
        DateTimeImmutable $dispatchedAt,
        ?DateTimeImmutable $respondBy = null,
    ) {
        $this->assembly = $assembly;
        $this->body = $body;
        $this->checksum = hash('sha256', $body);
        $this->locale = $locale;
        $this->meetingStartsAt = $meetingStartsAt;
        $this->noticeDays = $noticeDays;
        $this->bylawsLabel = $bylawsLabel;
        $this->jurisdiction = $jurisdiction;
        $this->rulebookVersion = $rulebookVersion;
        $this->dispatchedBy = $dispatchedBy;
        $this->dispatcherName = $dispatcherName;
        $this->dispatcherOffice = $dispatcherOffice;
        $this->dispatchedAt = $dispatchedAt;
        $this->respondBy = $respondBy?->setTime(0, 0);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAssembly(): Assembly
    {
        return $this->assembly;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function getChecksum(): string
    {
        return $this->checksum;
    }

    public function isIntact(): bool
    {
        return hash_equals($this->checksum, hash('sha256', $this->body));
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    public function getMeetingStartsAt(): ?DateTimeImmutable
    {
        return $this->meetingStartsAt;
    }

    public function getRespondBy(): ?DateTimeImmutable
    {
        return $this->respondBy;
    }

    public function getNoticeDays(): ?int
    {
        return $this->noticeDays;
    }

    public function getBylawsLabel(): ?string
    {
        return $this->bylawsLabel;
    }

    public function getJurisdiction(): string
    {
        return $this->jurisdiction;
    }

    public function getRulebookVersion(): string
    {
        return $this->rulebookVersion;
    }

    public function getDispatchedBy(): ?User
    {
        return $this->dispatchedBy;
    }

    public function getDispatcherName(): string
    {
        return $this->dispatcherName;
    }

    public function getDispatcherOffice(): ?string
    {
        return $this->dispatcherOffice;
    }

    public function getDispatchedAt(): DateTimeImmutable
    {
        return $this->dispatchedAt;
    }
}
