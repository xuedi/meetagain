<?php declare(strict_types=1);

namespace Tests\Unit\Service\Event;

use App\Calendar\Writer;
use App\Entity\Event;
use App\Entity\EventTranslation;
use App\Entity\Location;
use App\Entity\User;
use App\Filter\Event\DetailVisibility;
use App\Filter\Event\EventDetailVisibilityFilterInterface;
use App\Filter\Event\EventFilterResult;
use App\Filter\Event\EventFilterService;
use App\Publisher\UrlOwner\UrlOwnerProviderInterface;
use App\Repository\EventRepository;
use App\Service\Config\ConfigService;
use App\Service\Event\CalendarFeedService;
use App\Service\Seo\UrlOwnerService;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Tests\Unit\Stubs\BuildsAddresses;
use Tests\Unit\Stubs\EventStub;

class CalendarFeedServiceTest extends TestCase
{
    use BuildsAddresses;

    public function testRendersAnAccessibleEvent(): void
    {
        // Arrange
        $service = $this->service([$this->event(7)]);

        // Act
        $document = $service->renderFeed('example.org', 'en');

        // Assert
        self::assertStringContainsString('UID:event-7@example.org', $document);
        self::assertStringContainsString('SUMMARY:Salsa night', $document);
    }

    public function testAnEntryLinksTheHostThatOwnsTheEvent(): void
    {
        // Arrange
        $owner = new class implements UrlOwnerProviderInterface {
            public function getOwnerHost(string $route, array $parameters): ?string
            {
                return $route === 'app_event_details' && $parameters['id'] === 7 ? 'https://weiqi.example.org' : null;
            }
        };
        $service = $this->service([$this->event(7), $this->event(8)], owners: [$owner]);

        // Act
        $document = str_replace("\r\n ", '', $service->renderFeed('example.org', 'en'));

        // Assert
        self::assertStringContainsString('URL:https://weiqi.example.org/en/event/7', $document);
        self::assertStringContainsString('URL:https://example.org/en/event/8', $document);
    }

    public function testSkipsEventsWithoutATranslationInTheRequestedLocale(): void
    {
        // Arrange
        $service = $this->service([$this->event(7, language: 'de')]);

        // Act
        $document = $service->renderFeed('example.org', 'en');

        // Assert
        self::assertStringNotContainsString('BEGIN:VEVENT', $document);
    }

    public function testSkipsEventsTheFilterChainExcludes(): void
    {
        // Arrange
        $service = $this->service([$this->event(7), $this->event(8)], accessibleIds: [8]);

        // Act
        $document = $service->renderFeed('example.org', 'en');

        // Assert
        self::assertStringNotContainsString('UID:event-7@example.org', $document);
        self::assertStringContainsString('UID:event-8@example.org', $document);
    }

    public function testAChangedFilterResultRebuildsTheCachedFeed(): void
    {
        // Arrange
        $filter = $this->createStub(EventFilterService::class);
        $filter->method('getEventIdFilter')->willReturnOnConsecutiveCalls(new EventFilterResult([7, 8], true), new EventFilterResult([8], true));
        $service = $this->serviceWith([$this->event(7), $this->event(8)], $filter, new MockClock());
        $service->renderFeed('example.org', 'en');

        // Act
        $document = $service->renderFeed('example.org', 'en');

        // Assert
        self::assertStringNotContainsString('UID:event-7@example.org', $document);
        self::assertStringContainsString('UID:event-8@example.org', $document);
    }

    public function testAnUnchangedFilterResultServesTheCachedFeed(): void
    {
        // Arrange
        $filter = $this->createStub(EventFilterService::class);
        $filter->method('getEventIdFilter')->willReturn(EventFilterResult::noFilter());
        $cache = new ArrayAdapter();
        $clock = new MockClock();
        $this->serviceWith([$this->event(7)], $filter, $clock, $cache)->renderFeed('example.org', 'en');

        // Act
        $document = $this->serviceWith([], $filter, $clock, $cache)->renderFeed('example.org', 'en');

        // Assert
        self::assertStringContainsString('UID:event-7@example.org', $document);
    }

    public function testFallsBackToATwoHourDurationWhenTheEventHasNoStop(): void
    {
        // Arrange
        $service = $this->service([$this->event(7, stop: null)]);

        // Act
        $document = $service->renderFeed('example.org', 'en');

        // Assert
        self::assertStringContainsString('DTSTART:20260901T180000Z', $document);
        self::assertStringContainsString('DTEND:20260901T200000Z', $document);
    }

    public function testCanceledEventKeepsItsEntryAndGainsAPrefix(): void
    {
        // Arrange
        $service = $this->service([$this->event(7, canceled: true)]);

        // Act
        $document = $service->renderFeed('example.org', 'en');

        // Assert
        self::assertStringContainsString('STATUS:CANCELLED', $document);
        self::assertStringContainsString('SUMMARY:events.calendar_canceled_prefix Salsa night', $document);
    }

    public function testDescriptionIsStrippedOfMarkup(): void
    {
        // Arrange
        $service = $this->service([$this->event(7, teaser: '', description: '<p>First line</p><p>Second line</p>')]);

        // Act
        $document = $service->renderFeed('example.org', 'en');

        // Assert
        $unfolded = str_replace("\r\n ", '', $document);
        self::assertStringContainsString('DESCRIPTION:First line\nSecond line', $unfolded);
        self::assertStringNotContainsString('<p>', $unfolded);
    }

    #[TestWith(['de', 'München'])]
    #[TestWith(['en', 'Munich'])]
    public function testLocationIsASingleLineWithTheCityInTheLanguageOfTheFeed(string $locale, string $city): void
    {
        // Arrange
        $service = $this->service([$this->event(7, language: $locale, location: $this->location())]);

        // Act
        $document = $service->renderFeed('example.org', $locale);

        // Assert
        self::assertStringContainsString('LOCATION:Studio\, Main Street 1\, 80331 ' . $city, str_replace("\r\n ", '', $document));
    }

    public function testTheFeedLeavesOutTheVenueAndDescriptionOfAnEventGuestsMayNotSeeInDetail(): void
    {
        // Arrange
        $service = $this->service([$this->event(7, teaser: '', location: $this->location())], hidesDetails: true);

        // Act
        $document = str_replace("\r\n ", '', $service->renderFeed('example.org', 'en'));

        // Assert
        self::assertStringNotContainsString('LOCATION:', $document);
        self::assertStringNotContainsString('A long description', $document);
        self::assertStringContainsString('SUMMARY:Salsa night', $document);
    }

    public function testASingleEventWithoutVisibleDetailsKeepsOnlyItsTeaser(): void
    {
        // Arrange
        $service = $this->service([]);

        // Act
        $document = str_replace("\r\n ", '', (string) $service->renderEvent($this->event(7, location: $this->location()), 'example.org', 'en', false));

        // Assert
        self::assertStringNotContainsString('LOCATION:', $document);
        self::assertStringContainsString('DESCRIPTION:Come dance with us', $document);
    }

    public function testOutputIsByteIdenticalWithinTheSameHour(): void
    {
        // Arrange
        $early = $this->service([$this->event(7)], clock: new MockClock('2026-08-03 10:00:01'));
        $late = $this->service([$this->event(7)], clock: new MockClock('2026-08-03 10:59:59'));

        // Act
        $first = $early->renderFeed('example.org', 'en');
        $second = $late->renderFeed('example.org', 'en');

        // Assert
        self::assertSame($first, $second);
    }

    public function testOutputChangesInTheFollowingHour(): void
    {
        // Arrange
        $before = $this->service([$this->event(7)], clock: new MockClock('2026-08-03 10:59:59'));
        $after = $this->service([$this->event(7)], clock: new MockClock('2026-08-03 11:00:00'));

        // Act
        $first = $before->renderFeed('example.org', 'en');
        $second = $after->renderFeed('example.org', 'en');

        // Assert
        self::assertNotSame($first, $second);
    }

    public function testSingleEventRenderReturnsNullWhenTheLocaleHasNoTranslation(): void
    {
        // Arrange
        $service = $this->service([]);

        // Act
        $document = $service->renderEvent($this->event(7, language: 'de'), 'example.org', 'en', true);

        // Assert
        self::assertNull($document);
    }

    /**
     * @param list<Event> $events
     * @param list<int>|null $accessibleIds
     * @param list<UrlOwnerProviderInterface> $owners
     */
    private function service(
        array $events,
        ?array $accessibleIds = null,
        ?MockClock $clock = null,
        array $owners = [],
        bool $hidesDetails = false,
    ): CalendarFeedService {
        $filter = $this->createStub(EventFilterService::class);
        $filter->method('getEventIdFilter')->willReturn($accessibleIds === null ? EventFilterResult::noFilter() : new EventFilterResult($accessibleIds, true));

        return $this->serviceWith($events, $filter, $clock, owners: $owners, hidesDetails: $hidesDetails);
    }

    /**
     * @param list<Event> $events
     * @param list<UrlOwnerProviderInterface> $owners
     */
    private function serviceWith(
        array $events,
        EventFilterService $filter,
        ?MockClock $clock = null,
        ?ArrayAdapter $cache = null,
        array $owners = [],
        bool $hidesDetails = false,
    ): CalendarFeedService {
        $repository = $this->createStub(EventRepository::class);
        $repository->method('findForCalendarFeed')->willReturnCallback(static fn(
            DateTimeInterface $from,
            DateTimeInterface $until,
            int $limit,
            ?array $restrictTo,
        ): array => $restrictTo === null
            ? $events
            : array_values(array_filter($events, static fn(Event $event): bool => in_array($event->getId(), $restrictTo, true))));

        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator
            ->method('generate')
            ->willReturnCallback(static fn(string $route, array $parameters): string => sprintf('/en/event/%d', $parameters['id']));

        $config = $this->createStub(ConfigService::class);
        $config->method('getHost')->willReturn('https://example.org');

        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn(string $id): string => $id);

        $detailFilter = new class($hidesDetails) implements EventDetailVisibilityFilterInterface {
            public function __construct(
                private readonly bool $hides,
            ) {}

            public function isDetailVisible(Event $event, ?User $viewer): bool
            {
                return !$this->hides;
            }
        };

        return new CalendarFeedService(
            $repository,
            $filter,
            new DetailVisibility($this->createStub(Security::class), [$detailFilter]),
            new Writer(),
            $urlGenerator,
            new UrlOwnerService($config, $owners),
            $config,
            $translator,
            $clock ?? new MockClock('2026-08-03 10:17:33'),
            $this->addresses(),
            $cache ?? new ArrayAdapter(),
        );
    }

    private function event(
        int $id,
        string $language = 'en',
        bool $canceled = false,
        ?DateTimeInterface $stop = null,
        string $teaser = 'Come dance with us',
        string $description = 'A long description',
        ?Location $location = null,
    ): Event {
        $translation = new EventTranslation()
            ->setLanguage($language)
            ->setTitle('Salsa night')
            ->setTeaser($teaser)
            ->setDescription($description);

        $event = new EventStub()
            ->setId($id)
            ->setStart(new DateTimeImmutable('2026-09-01 18:00:00', new DateTimeZone('UTC')))
            ->setStop($stop)
            ->setLocation($location)
            ->setCanceled($canceled);

        $event->addTranslation($translation);

        return $event;
    }

    private function location(): Location
    {
        return new Location()
            ->setName('Studio')
            ->setStreet('Main Street 1')
            ->setPostcode('80331')
            ->setCityId(self::MUNICH);
    }
}
