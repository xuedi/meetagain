<?php declare(strict_types=1);

namespace App\Entity;

use App\Enum\EventStatus;
use App\Enum\EventType;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\ORM\Mapping\JoinTable;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
class Event
{
    public const int MAX_EXTERNAL_RSVP = 9999;
    public const int ONLINE_URL_MAX_LENGTH = 500;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    protected ?int $id = null;

    #[ORM\Column]
    private ?bool $initial = null;

    #[ORM\Column]
    private DateTimeImmutable $start;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $stop = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?EventSeries $series = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $user = null;

    #[ORM\ManyToOne]
    private ?Location $location = null;

    #[ORM\Column]
    private ?DateTimeImmutable $createdAt = null;

    #[ORM\ManyToMany(targetEntity: Host::class)]
    private Collection $host;

    #[JoinTable(name: 'event_rsvp')]
    #[ORM\ManyToMany(targetEntity: User::class, inversedBy: 'rsvp')]
    private Collection $rsvp;

    #[ORM\ManyToOne]
    private ?Image $previewImage = null;

    #[ORM\Column(nullable: true, enumType: EventType::class)]
    private ?EventType $type = null;

    #[ORM\Column(length: self::ONLINE_URL_MAX_LENGTH, nullable: true)]
    #[Assert\Length(max: self::ONLINE_URL_MAX_LENGTH, maxMessage: 'admin_event.validator_online_url_too_long')]
    #[Assert\Url(
        message: 'admin_event.validator_online_url_https',
        protocols: ['https'],
        requireTld: true,
        tldMessage: 'admin_event.validator_online_url_https',
    )]
    private ?string $onlineUrl = null;

    /**
     * @var Collection<int, EventTranslation>
     */
    #[ORM\OneToMany(targetEntity: EventTranslation::class, mappedBy: 'event', fetch: 'EAGER')]
    private Collection $translations;

    /**
     * @var Collection<int, Image>
     */
    #[ORM\OneToMany(targetEntity: Image::class, mappedBy: 'event')]
    private Collection $images;

    #[ORM\Column(type: 'string', length: 20, enumType: EventStatus::class)]
    private EventStatus $status = EventStatus::Draft;

    #[ORM\Column]
    private ?bool $featured = null;

    #[ORM\Column]
    private bool $canceled = false;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $canceledNoticeSentAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $rsvpNotificationSentAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $eventReminderSentAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $announcementSentAt = null;

    #[ORM\Column(options: ['default' => 0])]
    #[Assert\PositiveOrZero]
    private int $externalRsvp = 0;

    public function __construct()
    {
        $this->host = new ArrayCollection();
        $this->rsvp = new ArrayCollection();
        $this->images = new ArrayCollection();
        $this->translations = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function isInitial(): ?bool
    {
        return $this->initial;
    }

    public function setInitial(bool $initial): static
    {
        $this->initial = $initial;

        return $this;
    }

    public function isOverAt(DateTimeInterface $now): bool
    {
        return ($this->stop ?? $this->start) <= $now;
    }

    public function getStart(): DateTimeImmutable
    {
        return $this->start;
    }

    public function setStart(DateTimeImmutable $start): static
    {
        $this->start = $start;

        return $this;
    }

    public function getStop(): ?DateTimeImmutable
    {
        return $this->stop;
    }

    public function setStop(?DateTimeImmutable $stop): static
    {
        $this->stop = $stop;

        return $this;
    }

    public function getSeries(): ?EventSeries
    {
        return $this->series;
    }

    public function setSeries(?EventSeries $series): static
    {
        $this->series = $series;

        return $this;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): static
    {
        $this->user = $user;

        return $this;
    }

    public function getLocation(): ?Location
    {
        return $this->location;
    }

    public function setLocation(?Location $location): static
    {
        $this->location = $location;

        return $this;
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

    public function getHost(): Collection
    {
        return $this->host;
    }

    public function setHost(Collection $hosts): static
    {
        $this->host = $hosts;

        return $this;
    }

    public function addHost(Host $host): static
    {
        if (!$this->host->contains($host)) {
            $this->host->add($host);
        }

        return $this;
    }

    public function removeHost(Host $host): static
    {
        $this->host->removeElement($host);

        return $this;
    }

    public function getRsvp(): Collection
    {
        return $this->rsvp;
    }

    public function toggleRsvp(User $user): bool
    {
        if (!$this->rsvp->contains($user)) {
            $this->rsvp->add($user);

            return true;
        }
        $this->rsvp->removeElement($user);

        return false;
    }

    public function addRsvp(User $user): static
    {
        if (!$this->rsvp->contains($user)) {
            $this->rsvp->add($user);
        }

        return $this;
    }

    public function hasRsvp(User $user): bool
    {
        return $this->rsvp->contains($user);
    }

    public function removeRsvp(User $user): static
    {
        $this->rsvp->removeElement($user);

        return $this;
    }

    public function getPreviewImage(): ?Image
    {
        return $this->previewImage;
    }

    public function setPreviewImage(?Image $previewImage): static
    {
        $this->previewImage = $previewImage;

        return $this;
    }

    public function getType(): ?EventType
    {
        return $this->type;
    }

    public function setType(?EventType $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getOnlineUrl(): ?string
    {
        return $this->onlineUrl;
    }

    public function setOnlineUrl(?string $onlineUrl): static
    {
        $this->onlineUrl = $onlineUrl;

        return $this;
    }

    public function isOnline(): bool
    {
        return $this->onlineUrl !== null && $this->onlineUrl !== '';
    }

    public function hasMap(): bool
    {
        if (!$this->getLocation() instanceof Location) {
            return false;
        }

        return $this->getLocation()->getLatitude() !== null && $this->getLocation()->getLongitude() !== null;
    }

    public function getTitle(string $language): string
    {
        return $this->findTranslation($language)?->getTitle() ?? '';
    }

    public function getTeaser(string $language): string
    {
        return $this->findTranslation($language)?->getTeaser() ?? '';
    }

    public function getDescription(string $language): string
    {
        return $this->findTranslation($language)?->getDescription() ?? '';
    }

    public function getMetaDescription(string $language): string
    {
        $metaDescription = trim($this->findTranslation($language)?->getMetaDescription() ?? '');
        if ($metaDescription !== '') {
            return $metaDescription;
        }

        return $this->getTitle($language);
    }

    /**
     * @return Collection<int, EventTranslation>
     */
    public function getTranslation(): Collection
    {
        return $this->translations;
    }

    public function addTranslation(EventTranslation $translation): static
    {
        if (!$this->translations->contains($translation)) {
            $this->translations->add($translation);
            $translation->setEvent($this);
        }

        return $this;
    }

    public function removeTranslation(EventTranslation $translation): static
    {
        if ($this->translations->removeElement($translation) && $translation->getEvent() === $this) {
            $translation->setEvent(null);
        }

        return $this;
    }

    public function findTranslation(string $language): ?EventTranslation
    {
        foreach ($this->translations as $translation) {
            if ($translation->getLanguage() !== $language) {
                continue;
            }

            return $translation;
        }

        return null;
    }

    public function getStatus(): EventStatus
    {
        return $this->status;
    }

    public function setStatus(EventStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    /**
     * @return Collection<int, Image>
     */
    public function getImages(): Collection
    {
        return $this->images;
    }

    public function addImage(Image $image): static
    {
        if (!$this->images->contains($image)) {
            $this->images->add($image);
            $image->setEvent($this);
        }

        return $this;
    }

    public function removeImage(Image $image): static
    {
        if ($this->images->removeElement($image) && $image->getEvent() === $this) {
            $image->setEvent(null);
        }

        return $this;
    }

    public function isFeatured(): ?bool
    {
        return $this->featured;
    }

    public function setFeatured(bool $featured): static
    {
        $this->featured = $featured;

        return $this;
    }

    public function isCanceled(): bool
    {
        return $this->canceled;
    }

    public function setCanceled(bool $canceled): static
    {
        $this->canceled = $canceled;

        return $this;
    }

    public function getCanceledNoticeSentAt(): ?DateTimeImmutable
    {
        return $this->canceledNoticeSentAt;
    }

    public function setCanceledNoticeSentAt(?DateTimeImmutable $canceledNoticeSentAt): static
    {
        $this->canceledNoticeSentAt = $canceledNoticeSentAt;

        return $this;
    }

    public function getAnnouncementSentAt(): ?DateTimeImmutable
    {
        return $this->announcementSentAt;
    }

    public function setAnnouncementSentAt(?DateTimeImmutable $announcementSentAt): static
    {
        $this->announcementSentAt = $announcementSentAt;

        return $this;
    }

    public function getRsvpNotificationSentAt(): ?DateTimeImmutable
    {
        return $this->rsvpNotificationSentAt;
    }

    public function setRsvpNotificationSentAt(?DateTimeImmutable $rsvpNotificationSentAt): static
    {
        $this->rsvpNotificationSentAt = $rsvpNotificationSentAt;

        return $this;
    }

    public function getEventReminderSentAt(): ?DateTimeImmutable
    {
        return $this->eventReminderSentAt;
    }

    public function setEventReminderSentAt(?DateTimeImmutable $eventReminderSentAt): static
    {
        $this->eventReminderSentAt = $eventReminderSentAt;

        return $this;
    }

    public function getExternalRsvp(): int
    {
        return $this->externalRsvp;
    }

    public function setExternalRsvp(int $externalRsvp): static
    {
        $this->externalRsvp = $externalRsvp;

        return $this;
    }
}
