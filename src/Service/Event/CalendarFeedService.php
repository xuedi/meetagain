<?php declare(strict_types=1);

namespace App\Service\Event;

use App\Calendar\Entry;
use App\Calendar\Writer;
use App\Entity\Event;
use App\Filter\Event\DetailVisibility;
use App\Filter\Event\EventFilterService;
use App\Item\Location\AddressFormatter;
use App\Repository\EventRepository;
use App\Service\Config\ConfigService;
use App\Service\Seo\UrlOwnerService;
use DateTimeImmutable;
use DateTimeZone;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class CalendarFeedService
{
    private const int WINDOW_MONTHS = 12;
    private const int MAX_ENTRIES = 500;
    private const int DEFAULT_DURATION_HOURS = 2;
    private const int DESCRIPTION_LIMIT = 2000;

    public function __construct(
        private EventRepository $eventRepository,
        private EventFilterService $eventFilterService,
        private DetailVisibility $detailVisibility,
        private Writer $writer,
        private UrlGeneratorInterface $urlGenerator,
        private UrlOwnerService $urlOwner,
        private ConfigService $configService,
        private TranslatorInterface $translator,
        private ClockInterface $clock,
        private AddressFormatter $addresses,
        #[Autowire(service: 'cache.calendar_feed')]
        private CacheInterface $cache,
    ) {}

    public function renderFeed(string $host, string $locale, bool $useCache = true): string
    {
        $allowedEventIds = $this->eventFilterService->getEventIdFilter()->getEventIds();
        $entries = $useCache ? $this->cache->get($this->cacheKey($host, $locale, $allowedEventIds), function (ItemInterface $item) use (
                $locale,
                $allowedEventIds,
            ): array {
                $item->expiresAt($this->hourBoundary()->modify('+1 hour'));

                return $this->buildEntries($locale, $allowedEventIds);
            }) : $this->buildEntries($locale, $allowedEventIds);

        return $this->writer->write($entries, $this->calendarName($host, $locale), $this->hourBoundary());
    }

    public function renderEvent(Event $event, string $host, string $locale, bool $detailsVisible): ?string
    {
        $entry = $this->buildEntry($event, $locale, $detailsVisible);
        if (!$entry instanceof Entry) {
            return null;
        }

        return $this->writer->write([$entry], $this->calendarName($host, $locale), $this->hourBoundary());
    }

    /**
     * @param array<int>|null $allowedEventIds
     * @return list<Entry>
     */
    private function buildEntries(string $locale, ?array $allowedEventIds): array
    {
        $events = $this->eventRepository->findForCalendarFeed($this->windowStart(), $this->windowEnd(), self::MAX_ENTRIES, $allowedEventIds);
        $this->addresses->prime(array_map(static fn(Event $event): ?int => $event->getLocation()?->getCityId(), $events), $locale);

        $entries = [];
        foreach ($events as $event) {
            $entry = $this->buildEntry($event, $locale, $this->detailVisibility->isVisibleToGuests($event));
            if (!$entry instanceof Entry) {
                continue;
            }

            $entries[] = $entry;
        }

        return $entries;
    }

    private function buildEntry(Event $event, string $locale, bool $detailsVisible): ?Entry
    {
        $id = $event->getId();
        if ($id === null || $event->findTranslation($locale) === null) {
            return null;
        }

        $start = $event->getStart();
        $stop = $event->getStop();
        $end = $stop === null ? $start->modify('+' . self::DEFAULT_DURATION_HOURS . ' hours') : $stop;

        $url =
            $this->urlOwner->getOwnerHost('app_event_details', ['id' => $id])
            . $this->urlGenerator->generate('app_event_details', ['_locale' => $locale, 'id' => $id]);

        return new Entry(
            uid: sprintf('event-%d@%s', $id, $this->uidDomain()),
            summary: $this->buildSummary($event, $locale),
            description: $this->buildDescription($event, $locale, $url, $detailsVisible),
            url: $url,
            start: $start,
            end: $end,
            location: $detailsVisible ? $this->buildLocation($event, $locale) : null,
            cancelled: $event->isCanceled(),
        );
    }

    private function buildSummary(Event $event, string $locale): string
    {
        $title = $event->getTitle($locale);
        if (!$event->isCanceled()) {
            return $title;
        }

        return $this->translator->trans('events.calendar_canceled_prefix', [], null, $locale) . ' ' . $title;
    }

    private function buildDescription(Event $event, string $locale, string $url, bool $detailsVisible): string
    {
        $teaser = $this->normalize($event->getTeaser($locale));
        $useDescription = $teaser === '' && $detailsVisible;
        $body = $useDescription ? $this->normalize($event->getDescription($locale)) : $teaser;

        if (mb_strlen($body) > self::DESCRIPTION_LIMIT) {
            $body = mb_substr($body, 0, self::DESCRIPTION_LIMIT) . '...';
        }

        return $body === '' ? $url : $body . "\n\n" . $url;
    }

    private function buildLocation(Event $event, string $locale): ?string
    {
        $location = $event->getLocation();
        if ($location === null) {
            return null;
        }

        $lines = $this->addresses->lines($location, $locale);

        return $lines === [] ? null : implode(', ', $lines);
    }

    private function normalize(string $value): string
    {
        $withBreaks = preg_replace('#<(?:br\s*/?|/p|/div|/li|/h[1-6])\s*>#i', "\n", $value) ?? $value;
        $decoded = html_entity_decode(strip_tags($withBreaks), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $collapsed = preg_replace(['/[^\S\n]+/u', '/\s*\n\s*/u', '/\n{3,}/u'], [' ', "\n", "\n\n"], $decoded);

        return trim($collapsed ?? $decoded);
    }

    private function calendarName(string $host, string $locale): string
    {
        return $host . ' - ' . $this->translator->trans('events.calendar_name', [], null, $locale);
    }

    private function uidDomain(): string
    {
        $host = parse_url($this->configService->getHost(), PHP_URL_HOST);

        return is_string($host) ? $host : 'localhost';
    }

    /** @param array<int>|null $allowedEventIds */
    private function cacheKey(string $host, string $locale, ?array $allowedEventIds): string
    {
        if ($allowedEventIds !== null) {
            sort($allowedEventIds);
        }
        $scope = $allowedEventIds === null ? 'all' : hash('xxh128', implode(',', $allowedEventIds));

        return sprintf('calendar_feed.%s.%s.%s', hash('xxh128', $host), $locale, $scope);
    }

    private function hourBoundary(): DateTimeImmutable
    {
        $now = $this->clock->now()->setTimezone(new DateTimeZone('UTC'));

        return $now->setTime((int) $now->format('G'), 0);
    }

    private function windowStart(): DateTimeImmutable
    {
        return $this->hourBoundary()->setTime(0, 0)->modify('-1 day');
    }

    private function windowEnd(): DateTimeImmutable
    {
        return $this
            ->hourBoundary()
            ->setTime(0, 0)
            ->modify('+' . self::WINDOW_MONTHS . ' months');
    }
}
