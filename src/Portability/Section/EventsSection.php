<?php declare(strict_types=1);

namespace App\Portability\Section;

use App\Entity\Event;
use App\Entity\EventSeries;
use App\Entity\EventTranslation;
use App\Entity\Host;
use App\Entity\Image;
use App\Entity\Location;
use App\Entity\User;
use App\Enum\EventInterval;
use App\Enum\EventStatus;
use App\Enum\EventType;
use App\Enum\ImageType;
use App\Portability\ImageWriterInterface;
use App\Portability\ImportContext;
use App\Portability\Outcome;
use App\Portability\PurgeContext;
use App\Portability\Scope;
use App\Portability\SectionInterface;
use App\Repository\LocationRepository;
use App\Service\Config\LanguageService;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;
use Override;

readonly class EventsSection implements SectionInterface
{
    public function __construct(
        private EntityManagerInterface $em,
        private LocationRepository $locationRepository,
        private LanguageService $languageService,
    ) {}

    #[Override]
    public function getKey(): string
    {
        return 'events';
    }

    #[Override]
    public function getOrder(): int
    {
        return 40;
    }

    #[Override]
    public function export(Scope $scope, ImageWriterInterface $images): array
    {
        if ($scope->eventIds === []) {
            return [];
        }

        $rows = [];
        foreach ($this->em->getRepository(Event::class)->findBy(['id' => $scope->eventIds], ['id' => 'ASC']) as $event) {
            $titles = [];
            $descriptions = [];
            $teasers = [];
            $metaDescriptions = [];
            foreach ($event->getTranslation() as $translation) {
                $language = $translation->getLanguage();
                $titles[$language] = $translation->getTitle();
                $descriptions[$language] = $translation->getDescription();
                if ($translation->getTeaser() !== null) {
                    $teasers[$language] = $translation->getTeaser();
                }
                if ($translation->getMetaDescription() !== null) {
                    $metaDescriptions[$language] = $translation->getMetaDescription();
                }
            }
            ksort($titles);
            ksort($descriptions);
            ksort($teasers);
            ksort($metaDescriptions);

            $hostRefs = array_values(array_map(static fn(Host $host): int => (int) $host->getId(), $event->getHost()->toArray()));
            sort($hostRefs);

            $rows[] = [
                'ref' => (int) $event->getId(),
                'initial' => $event->isInitial() ?? true,
                'titles' => $titles,
                'descriptions' => $descriptions,
                'teasers' => $teasers,
                'meta_descriptions' => $metaDescriptions,
                'start' => $event->getStart()->format(DateTimeInterface::ATOM),
                'stop' => $event->getStop()?->format(DateTimeInterface::ATOM),
                'status' => $event->getStatus()->value,
                'type' => $event->getType()?->name,
                'series_ref' => $event->getSeries()?->getId(),
                'featured' => $event->isFeatured() ?? false,
                'location_ref' => $event->getLocation()?->getId(),
                'online_url' => $event->getOnlineUrl(),
                'host_refs' => $hostRefs,
                'external_rsvp' => $event->getExternalRsvp(),
                'announcement_sent_at' => $event->getAnnouncementSentAt()?->format(DateTimeInterface::ATOM),
                'creator_email' => $scope->creditEmail($event->getUser()),
                'image_file' => $event->getPreviewImage() instanceof Image ? $images->addImage($event->getPreviewImage()) : null,
            ];
        }

        return $rows;
    }

    #[Override]
    public function import(array $rows, ImportContext $context): void
    {
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $start = new DateTimeImmutable((string) ($row['start'] ?? ''));
            $existing = $this->findEvent($start, $row, $context->resolveRef(Location::class, $row['location_ref'] ?? null));
            if ($existing instanceof Event) {
                if (isset($row['ref'])) {
                    $context->mapRef(Event::class, (int) $row['ref'], $existing);
                }
                $context->count($this->getKey(), Outcome::Matched);
                continue;
            }

            $event = new Event();
            $event->setInitial((bool) ($row['initial'] ?? true));
            $event->setExternalRsvp((int) ($row['external_rsvp'] ?? 0));
            $event->setFeatured((bool) ($row['featured'] ?? false));
            $event->setCanceled(false);
            $event->setCreatedAt(new DateTimeImmutable());
            $event->setStart($start);
            $event->setLocation($this->resolveLocation($row, $context));
            $event->setOnlineUrl($this->onlineUrl($row));
            $event->setStatus(EventStatus::tryFrom((string) ($row['status'] ?? '')) ?? EventStatus::Published);

            if (isset($row['announcement_sent_at']) && $row['announcement_sent_at'] !== '') {
                $event->setAnnouncementSentAt(new DateTimeImmutable((string) $row['announcement_sent_at']));
            }

            if (isset($row['stop']) && $row['stop'] !== '') {
                $event->setStop(new DateTimeImmutable((string) $row['stop']));
            }

            if (isset($row['type']) && $row['type'] !== '') {
                $event->setType($this->eventType($row['type']));
            }

            $series = $context->resolveRef(EventSeries::class, $row['series_ref'] ?? null);
            if ($series instanceof EventSeries) {
                $event->setSeries($series);
            } elseif (isset($row['recurring_rule']) && $row['recurring_rule'] !== '') {
                // pre-1.1 exports carried the rule on the event - synthesize a series for it
                $event->setSeries($this->createLegacySeries($row));
            }

            $event->setUser($context->resolveCreatedUser($row['creator_email'] ?? null) ?? $context->getSystemUser());

            $this->addTranslations($event, $row);

            foreach (is_array($row['host_refs'] ?? null) ? $row['host_refs'] : [] as $hostRef) {
                $host = $context->resolveRef(Host::class, $hostRef);
                if ($host instanceof Host) {
                    $event->addHost($host);
                }
            }

            $image = $context->importImage($row['image_file'] ?? null, ImageType::EventTeaser);
            if ($image instanceof Image) {
                $event->setPreviewImage($image);
            }

            $this->em->persist($event);
            if (isset($row['ref'])) {
                $context->mapRef(Event::class, (int) $row['ref'], $event);
            }
            $context->count($this->getKey(), Outcome::Created);
        }
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function onlineUrl(array $row): ?string
    {
        $url = $row['online_url'] ?? null;
        if (!is_string($url) || !str_starts_with($url, 'https://') || mb_strlen($url) > Event::ONLINE_URL_MAX_LENGTH) {
            return null;
        }

        return $url;
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function findEvent(DateTimeImmutable $start, array $row, ?Location $location): ?Event
    {
        $titles = is_array($row['titles'] ?? null) ? $row['titles'] : [];
        $locale = $this->keyLocale($titles);
        if ($locale === null) {
            return null;
        }

        $title = (string) $titles[$locale];
        $hasLocation = $location instanceof Location && $location->getId() !== null;
        $candidates = $this->em->getRepository(Event::class)->findBy($hasLocation ? ['start' => $start, 'location' => $location] : ['start' => $start]);

        foreach ($candidates as $candidate) {
            if ($candidate->getTitle($locale) === $title) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * @param array<array-key, mixed> $titles
     */
    private function keyLocale(array $titles): ?string
    {
        $default = $this->languageService->getEnabledCodes()[0] ?? null;
        if ($default !== null && isset($titles[$default])) {
            return $default;
        }

        ksort($titles);
        $first = array_key_first($titles);

        return $first === null ? null : (string) $first;
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function addTranslations(Event $event, array $row): void
    {
        $titles = is_array($row['titles'] ?? null) ? $row['titles'] : [];
        $descriptions = is_array($row['descriptions'] ?? null) ? $row['descriptions'] : [];
        $teasers = is_array($row['teasers'] ?? null) ? $row['teasers'] : [];
        $metaDescriptions = is_array($row['meta_descriptions'] ?? null) ? $row['meta_descriptions'] : [];

        foreach ($titles as $language => $title) {
            $translation = new EventTranslation();
            $translation->setLanguage((string) $language);
            $translation->setTitle((string) $title);
            $translation->setDescription((string) ($descriptions[$language] ?? ''));
            $translation->setTeaser(isset($teasers[$language]) ? (string) $teasers[$language] : null);
            $translation->setMetaDescription(isset($metaDescriptions[$language]) ? (string) $metaDescriptions[$language] : null);
            $event->addTranslation($translation);
            $this->em->persist($translation);
        }
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function resolveLocation(array $row, ImportContext $context): Location
    {
        $location = $context->resolveRef(Location::class, $row['location_ref'] ?? null);
        if ($location !== null) {
            return $location;
        }

        $location = $this->locationRepository->findOneBy([]);
        if ($location !== null) {
            return $location;
        }

        return $this->createFallbackLocation($context->getSystemUser());
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function createLegacySeries(array $row): EventSeries
    {
        $titles = is_array($row['titles'] ?? null) ? $row['titles'] : [];
        $name = (string) ($titles['en'] ?? (reset($titles) ?: 'Imported series'));

        $series = new EventSeries();
        $series->setName($name !== '' ? $name : 'Imported series');
        $series->setRule($this->interval($row['recurring_rule']));
        $series->setCreatedAt(new DateTimeImmutable());

        $this->em->persist($series);

        return $series;
    }

    private function eventType(mixed $name): ?EventType
    {
        foreach (EventType::cases() as $case) {
            if ($case->name === $name) {
                return $case;
            }
        }

        return null;
    }

    private function interval(mixed $name): ?EventInterval
    {
        foreach (EventInterval::cases() as $case) {
            if ($case->name === $name) {
                return $case;
            }
        }

        return null;
    }

    private function createFallbackLocation(User $user): Location
    {
        $location = new Location();
        $location->setName('Unknown');
        $location->setDescription('');
        $location->setStreet('');
        $location->setCity('');
        $location->setPostcode('');
        $location->setUser($user);
        $location->setCreatedAt(new DateTimeImmutable());

        $this->em->persist($location);

        return $location;
    }

    #[Override]
    public function purge(PurgeContext $context): void
    {
        $this->em->createQuery('UPDATE App\Entity\Image i SET i.event = NULL WHERE i.event IS NOT NULL')->execute();
        $this->em->createQuery('DELETE App\Entity\EventTranslation e')->execute();
        $this->em->createQuery('DELETE App\Entity\Event e')->execute();
    }
}
