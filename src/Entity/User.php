<?php declare(strict_types=1);

namespace App\Entity;

use App\DateFormat\DateStyle;
use App\DateFormat\TimeStyle;
use App\Enum\UserRole;
use App\Enum\UserStatus;
use App\Repository\UserRepository;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Override;
use SensitiveParameter;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\EquatableInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: '`user`')]
#[ORM\UniqueConstraint(name: 'UNIQ_IDENTIFIER_EMAIL', fields: ['email'])]
#[UniqueEntity(fields: ['email'], message: 'security.validator_email_unique')]
class User implements UserInterface, PasswordAuthenticatedUserInterface, EquatableInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    protected ?int $id = null;

    public const int NAME_MAX_LENGTH = 32;
    public const int PASSWORD_MIN_LENGTH = 5;
    public const string ERASED_EMAIL_DOMAIN = 'erased.invalid';
    public const string CONFIRMATION_LINK_LIFETIME = '+5 days';
    public const string INFO_PANEL_KEY_PATTERN = '/^[a-z0-9_.]{1,120}$/';
    public const int HIDDEN_INFO_PANELS_MAX = 200;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $name = null;

    #[ORM\Column(length: 180)]
    private ?string $email = null;

    #[ORM\Column(enumType: UserRole::class)]
    private UserRole $role = UserRole::User;

    #[ORM\Column]
    private ?string $password = null;

    #[ORM\Column]
    private ?DateTimeImmutable $createdAt = null;

    #[ORM\Column]
    private ?DateTimeImmutable $lastLogin = null;

    #[ORM\ManyToMany(targetEntity: Event::class, mappedBy: 'rsvp')]
    private Collection $rsvp;

    #[ORM\Column(length: 2)]
    private string $locale = 'en';

    #[ORM\Column(length: 20, nullable: true, enumType: DateStyle::class)]
    private ?DateStyle $dateStyle = null;

    #[ORM\Column(length: 8, nullable: true, enumType: TimeStyle::class)]
    private ?TimeStyle $timeStyle = null;

    #[ORM\Column(enumType: UserStatus::class)]
    private ?UserStatus $status = null;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $blockedUntil = null;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $deletionRequestedAt = null;

    #[ORM\Column]
    private bool $public = true;

    #[ORM\Column(nullable: true)]
    private ?int $cityId = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $regcode = null;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $regcodeExpiresAt = null;

    #[ORM\OneToOne(cascade: ['persist', 'remove'])]
    private ?Image $image = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $bio = null;

    #[ORM\Column]
    private bool $verified = false;

    #[ORM\Embedded(class: RestrictionState::class, columnPrefix: false)]
    private RestrictionState $restriction;

    #[ORM\Column]
    private ?bool $osmConsent = false;

    #[ORM\Column]
    private ?bool $tagging = true;

    #[ORM\OneToMany(targetEntity: Activity::class, mappedBy: 'user')]
    private Collection $activities;

    #[ORM\ManyToMany(targetEntity: self::class, inversedBy: 'followers')]
    private Collection $following;

    #[ORM\ManyToMany(targetEntity: self::class, mappedBy: 'following')]
    private Collection $followers;

    #[ORM\Column]
    private ?bool $notification = null;

    #[ORM\Column(nullable: true)]
    private ?array $notificationSettings = null;

    /** @var list<string>|null */
    #[ORM\Column(nullable: true)]
    private ?array $hiddenInfoPanels = null;

    /** @var array<string, string>|null */
    #[ORM\Column(nullable: true)]
    private ?array $languageFlags = null;

    public function __construct()
    {
        $this->restriction = new RestrictionState();
        $this->rsvp = new ArrayCollection();
        $this->activities = new ArrayCollection();
        $this->followers = new ArrayCollection();
        $this->following = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = $email;

        return $this;
    }

    #[Override]
    public function getUserIdentifier(): string
    {
        return (string) $this->email;
    }

    /** @return list<string> */
    #[Override]
    public function getRoles(): array
    {
        return [$this->role->toRoleString()];
    }

    public function getRole(): UserRole
    {
        return $this->role;
    }

    public function setRole(UserRole $role): static
    {
        $this->role = $role;

        return $this;
    }

    #[Override]
    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(#[SensitiveParameter] string $password): static
    {
        $this->password = $password;

        return $this;
    }

    // Kept after Symfony 8 dropped eraseCredentials() from UserInterface: still called by our own code
    public function eraseCredentials(): void {}

    #[Override]
    public function isEqualTo(UserInterface $user): bool
    {
        if (!$user instanceof self) {
            return false;
        }

        if ($user->getId() !== $this->getId() || $user->getStatus() !== $this->getStatus()) {
            return false;
        }

        if ($user->getRole() !== $this->getRole() || $user->getUserIdentifier() !== $this->getUserIdentifier()) {
            return false;
        }

        return hash_equals((string) $this->getPassword(), (string) $user->getPassword());
    }

    public function getCreatedAt(): ?DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getRsvpEvents(): Collection
    {
        return $this->rsvp;
    }

    public function addRsvpEvent(Event $event): static
    {
        if (!$this->rsvp->contains($event)) {
            $this->rsvp->add($event);
            $event->addRsvp($this);
        }

        return $this;
    }

    public function removeRsvpEvent(Event $event): static
    {
        if ($this->rsvp->removeElement($event)) {
            $event->removeRsvp($this);
        }

        return $this;
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    public function setLocale(string $locale): static
    {
        $this->locale = $locale;

        return $this;
    }

    public function getDateStyle(): ?DateStyle
    {
        return $this->dateStyle;
    }

    public function setDateStyle(?DateStyle $dateStyle): static
    {
        $this->dateStyle = $dateStyle;

        return $this;
    }

    public function getTimeStyle(): ?TimeStyle
    {
        return $this->timeStyle;
    }

    public function setTimeStyle(?TimeStyle $timeStyle): static
    {
        $this->timeStyle = $timeStyle;

        return $this;
    }

    public function getStatus(): UserStatus
    {
        return $this->status;
    }

    public function setStatus(UserStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getBlockedUntil(): ?DateTimeImmutable
    {
        return $this->blockedUntil;
    }

    public function setBlockedUntil(?DateTimeImmutable $blockedUntil): static
    {
        $this->blockedUntil = $blockedUntil;

        return $this;
    }

    public function getDeletionRequestedAt(): ?DateTimeImmutable
    {
        return $this->deletionRequestedAt;
    }

    public function setDeletionRequestedAt(?DateTimeImmutable $deletionRequestedAt): static
    {
        $this->deletionRequestedAt = $deletionRequestedAt;

        return $this;
    }

    public function isDeleted(): bool
    {
        return $this->status === UserStatus::Deleted;
    }

    public function isErased(): bool
    {
        return str_ends_with((string) $this->email, '@' . self::ERASED_EMAIL_DOMAIN);
    }

    public function getCityId(): ?int
    {
        return $this->cityId;
    }

    public function setCityId(?int $cityId): static
    {
        $this->cityId = $cityId;

        return $this;
    }

    public function isPublic(): bool
    {
        return $this->public;
    }

    public function setPublic(bool $public): static
    {
        $this->public = $public;

        return $this;
    }

    public function getRegcode(): ?string
    {
        return $this->regcode;
    }

    public function setRegcode(?string $regcode): static
    {
        $this->regcode = $regcode;

        return $this;
    }

    public function getRegcodeExpiresAt(): ?DateTimeImmutable
    {
        return $this->regcodeExpiresAt;
    }

    public function setRegcodeExpiresAt(?DateTimeImmutable $regcodeExpiresAt): static
    {
        $this->regcodeExpiresAt = $regcodeExpiresAt;

        return $this;
    }

    public function isRegcodeExpired(): bool
    {
        if ($this->regcodeExpiresAt === null) {
            return false;
        }

        return $this->regcodeExpiresAt < new DateTimeImmutable();
    }

    public function getImage(): ?Image
    {
        return $this->image;
    }

    public function setImage(?Image $image): static
    {
        $this->image = $image;

        return $this;
    }

    public function getBio(): ?string
    {
        return $this->bio;
    }

    public function setBio(?string $bio): static
    {
        $this->bio = $bio;

        return $this;
    }

    public function isVerified(): bool
    {
        return $this->verified;
    }

    public function setVerified(bool $verified): static
    {
        $this->verified = $verified;

        return $this;
    }

    /**
     * @return Collection<int, Activity>
     */
    public function getActivities(): Collection
    {
        return $this->activities;
    }

    public function addActivity(Activity $activity): static
    {
        if (!$this->activities->contains($activity)) {
            $this->activities->add($activity);
            $activity->setUser($this);
        }

        return $this;
    }

    public function removeActivity(Activity $activity): static
    {
        if ($this->activities->removeElement($activity) && $activity->getUser() === $this) {
            $activity->setUser(null);
        }

        return $this;
    }

    public function getFollowers(): Collection
    {
        return $this->followers;
    }

    public function addFollower(User $user): void
    {
        if ($this->getId() === $user->getId()) {
            return;
        }
        if ($this->followers->contains($user)) {
            return;
        }
        $this->followers->add($user);
    }

    public function removeFollower(User $user): void
    {
        if ($this->followers->contains($user)) {
            $this->followers->removeElement($user);
        }
    }

    public function getFollowing(): Collection
    {
        return $this->following;
    }

    public function addFollowing(User $user): void
    {
        if ($this->getId() === $user->getId()) {
            return;
        }
        if ($this->following->contains($user)) {
            return;
        }
        $this->following->add($user);
    }

    public function removeFollowing(User $user): void
    {
        if ($this->following->contains($user)) {
            $this->following->removeElement($user);
        }
    }

    public function isRestricted(): ?bool
    {
        return $this->restriction->isRestricted();
    }

    public function setRestricted(bool $restricted): static
    {
        $this->restriction->setRestricted($restricted);

        return $this;
    }

    public function getRestrictionReason(): ?string
    {
        return $this->restriction->getReason();
    }

    public function setRestrictionReason(?string $restrictionReason): static
    {
        $this->restriction->setReason($restrictionReason);

        return $this;
    }

    public function getRestrictedAt(): ?DateTimeImmutable
    {
        return $this->restriction->getSince();
    }

    public function setRestrictedAt(?DateTimeImmutable $restrictedAt): static
    {
        $this->restriction->setSince($restrictedAt);

        return $this;
    }

    public function isOsmConsent(): ?bool
    {
        return $this->osmConsent;
    }

    public function setOsmConsent(bool $osmConsent): static
    {
        $this->osmConsent = $osmConsent;

        return $this;
    }

    public function getLastLogin(): ?DateTimeImmutable
    {
        return $this->lastLogin;
    }

    public function setLastLogin(DateTimeImmutable $lastLogin): static
    {
        $this->lastLogin = $lastLogin;

        return $this;
    }

    public function isTagging(): ?bool
    {
        return $this->tagging;
    }

    public function setTagging(bool $tagging): static
    {
        $this->tagging = $tagging;

        return $this;
    }

    public function isNotification(): ?bool
    {
        return $this->notification;
    }

    public function setNotification(bool $notification): static
    {
        $this->notification = $notification;

        return $this;
    }

    public function getNotificationSettings(): NotificationSettings
    {
        return NotificationSettings::fromJson($this->notificationSettings);
    }

    public function setNotificationSettings(?NotificationSettings $notificationSettings): static
    {
        $this->notificationSettings = $notificationSettings->jsonSerialize();

        return $this;
    }

    /** @return list<string> */
    public function getHiddenInfoPanels(): array
    {
        return $this->hiddenInfoPanels ?? [];
    }

    public function isInfoPanelHidden(string $key): bool
    {
        return in_array($key, $this->getHiddenInfoPanels(), true);
    }

    public function setInfoPanelHidden(string $key, bool $hidden): static
    {
        $keys = array_values(array_diff($this->getHiddenInfoPanels(), [$key]));
        if ($hidden && count($keys) < self::HIDDEN_INFO_PANELS_MAX) {
            $keys[] = $key;
        }
        $this->hiddenInfoPanels = $keys === [] ? null : $keys;

        return $this;
    }

    /** @return array<string, string> country code, keyed by language code */
    public function getLanguageFlags(): array
    {
        return $this->languageFlags ?? [];
    }

    public function getLanguageFlag(string $code): ?string
    {
        return $this->getLanguageFlags()[$code] ?? null;
    }

    public function setLanguageFlag(string $code, ?string $country): static
    {
        $flags = $this->getLanguageFlags();
        unset($flags[$code]);
        if ($country !== null) {
            $flags[$code] = $country;
        }
        $this->languageFlags = $flags === [] ? null : $flags;

        return $this;
    }

    public function clearHiddenInfoPanels(): static
    {
        $this->hiddenInfoPanels = null;

        return $this;
    }
}
