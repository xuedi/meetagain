<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use App\Entity\User;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use LogicException;
use Plugin\Association\Jurisdiction\MinutesSigners;
use Plugin\Association\Repository\MinutesRepository;
use SortDirection;

#[ORM\Entity(repositoryClass: MinutesRepository::class)]
#[ORM\Table(name: 'plg_association_minutes')]
#[ORM\UniqueConstraint(name: 'uniq_association_minutes_version', columns: ['meeting_id', 'version'])]
class Minutes
{
    public const string NOTE_OPENING = 'opening';
    public const string NOTE_CLOSING = 'closing';

    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Meeting::class, inversedBy: 'minutes')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Meeting $meeting;

    #[ORM\Column]
    private int $version;

    #[ORM\Column(length: 16, enumType: MinutesState::class)]
    private MinutesState $state = MinutesState::Draft;

    /** @var array<array-key, string> */
    #[ORM\Column(type: Types::JSON)]
    private array $notes = [];

    #[ORM\Column(length: 32, enumType: MinutesSigners::class)]
    private MinutesSigners $signers;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $body = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $checksum = null;

    #[ORM\Column(length: 8)]
    private string $locale;

    #[ORM\Column(length: 191, nullable: true)]
    private ?string $bylawsLabel;

    #[ORM\Column(length: 8)]
    private string $jurisdiction;

    #[ORM\Column(length: 32)]
    private string $rulebookVersion;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $startedBy;

    #[ORM\Column]
    private DateTimeImmutable $startedAt;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $submittedAt = null;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $frozenAt = null;

    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Minutes $supersedes;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $correctionReason;

    /** @var Collection<int, Signature> */
    #[ORM\OneToMany(targetEntity: Signature::class, mappedBy: 'minutes', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => SortDirection::Ascending])]
    private Collection $signatures;

    public function __construct(
        Meeting $meeting,
        int $version,
        MinutesSigners $signers,
        ?User $startedBy,
        DateTimeImmutable $startedAt,
        ?self $supersedes = null,
        ?string $correctionReason = null,
    ) {
        $this->meeting = $meeting;
        $this->version = $version;
        $this->signers = $signers;
        $this->locale = $meeting->getAssembly()->getLocale();
        $this->bylawsLabel = $meeting->getBylawsLabel();
        $this->jurisdiction = $meeting->getJurisdiction();
        $this->rulebookVersion = $meeting->getRulebookVersion();
        $this->startedBy = $startedBy;
        $this->startedAt = $startedAt;
        $this->supersedes = $supersedes;
        $this->correctionReason = $correctionReason;
        $this->notes = $supersedes?->getNotes() ?? [];
        $this->signatures = new ArrayCollection();
        $meeting->addMinutes($this);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMeeting(): Meeting
    {
        return $this->meeting;
    }

    public function getVersion(): int
    {
        return $this->version;
    }

    public function getState(): MinutesState
    {
        return $this->state;
    }

    public function isDraft(): bool
    {
        return $this->state === MinutesState::Draft;
    }

    public function isSigning(): bool
    {
        return $this->state === MinutesState::Signing;
    }

    public function isFrozen(): bool
    {
        return $this->state === MinutesState::Frozen;
    }

    /**
     * @return array<array-key, string>
     */
    public function getNotes(): array
    {
        return $this->notes;
    }

    public function note(string $key): ?string
    {
        return $this->notes[$key] ?? null;
    }

    /**
     * @param array<array-key, string> $notes
     */
    public function setNotes(array $notes): void
    {
        $this->requireState(MinutesState::Draft);
        $this->notes = $notes;
    }

    public function getSigners(): MinutesSigners
    {
        return $this->signers;
    }

    public function getBody(): ?string
    {
        return $this->body;
    }

    public function getChecksum(): ?string
    {
        return $this->checksum;
    }

    public function isIntact(): bool
    {
        return $this->body !== null && $this->checksum !== null && hash_equals($this->checksum, hash('sha256', $this->body));
    }

    public function getLocale(): string
    {
        return $this->locale;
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

    public function getStartedBy(): ?User
    {
        return $this->startedBy;
    }

    public function getStartedAt(): DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function getSubmittedAt(): ?DateTimeImmutable
    {
        return $this->submittedAt;
    }

    public function getFrozenAt(): ?DateTimeImmutable
    {
        return $this->frozenAt;
    }

    public function getSupersedes(): ?self
    {
        return $this->supersedes;
    }

    public function getCorrectionReason(): ?string
    {
        return $this->correctionReason;
    }

    /**
     * @return list<Signature>
     */
    public function getSignatures(): array
    {
        return array_values($this->signatures->toArray());
    }

    public function signatureFor(SignatureRole $role): ?Signature
    {
        foreach ($this->signatures as $signature) {
            if ($signature->getRole() === $role) {
                return $signature;
            }
        }

        return null;
    }

    /**
     * @return list<SignatureRole>
     */
    public function missingRoles(): array
    {
        $missing = [];
        foreach ($this->signers->roles() as $role) {
            if ($this->signatureFor($role) === null) {
                $missing[] = $role;
            }
        }

        return $missing;
    }

    public function submit(MinutesSigners $signers, string $body, DateTimeImmutable $at): void
    {
        $this->requireState(MinutesState::Draft);
        $this->signers = $signers;
        $this->body = $body;
        $this->checksum = hash('sha256', $body);
        $this->submittedAt = $at;
        $this->state = MinutesState::Signing;
    }

    public function reopen(): void
    {
        $this->requireState(MinutesState::Signing);
        $this->signatures->clear();
        $this->body = null;
        $this->checksum = null;
        $this->submittedAt = null;
        $this->state = MinutesState::Draft;
    }

    public function sign(Signature $signature): void
    {
        $this->requireState(MinutesState::Signing);
        $this->signatures->add($signature);
    }

    public function freeze(DateTimeImmutable $at): void
    {
        $this->requireState(MinutesState::Signing);
        $this->frozenAt = $at;
        $this->state = MinutesState::Frozen;
    }

    public function supersede(): void
    {
        $this->requireState(MinutesState::Frozen);
        $this->state = MinutesState::Superseded;
    }

    /**
     * @param array<array-key, string> $notes
     */
    public function restore(
        MinutesState $state,
        array $notes,
        ?string $body,
        ?DateTimeImmutable $submittedAt,
        ?DateTimeImmutable $frozenAt,
        ?string $bylawsLabel,
        string $jurisdiction,
        string $rulebookVersion,
        string $locale,
    ): void {
        $this->state = $state;
        $this->notes = $notes;
        $this->body = $body;
        $this->checksum = $body === null ? null : hash('sha256', $body);
        $this->submittedAt = $submittedAt;
        $this->frozenAt = $frozenAt;
        $this->bylawsLabel = $bylawsLabel;
        $this->jurisdiction = $jurisdiction;
        $this->rulebookVersion = $rulebookVersion;
        $this->locale = $locale;
    }

    public function restoreSignature(Signature $signature): void
    {
        $this->signatures->add($signature);
    }

    /**
     * @param array<array-key, string> $notes
     */
    public function anonymise(string $body, array $notes): void
    {
        $this->notes = $notes;
        $this->body = $this->body === null ? null : $body;
        $this->checksum = $this->body === null ? null : hash('sha256', $body);
    }

    private function requireState(MinutesState $state): void
    {
        if ($this->state !== $state) {
            throw new LogicException(sprintf('Minutes in state %s, expected %s.', $this->state->value, $state->value));
        }
    }
}
