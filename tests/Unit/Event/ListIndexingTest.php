<?php declare(strict_types=1);

namespace Tests\Unit\Event;

use App\Event\ListIndexing;
use App\Filter\Event\EventFilterService;
use App\Filter\Sitemap\SitemapEventLocaleFilterInterface;
use App\Publisher\AlternateLinks\AlternateLinkProviderInterface;
use App\Repository\EventRepository;
use App\Service\Config\LanguageService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

class ListIndexingTest extends TestCase
{
    private const array ENABLED = ['en', 'de', 'fr', 'es'];

    /**
     * @param array<int, list<string>> $languagesByEventId
     * @param list<int> $accessibleIds
     * @param array<int, string[]>|null $allowedByEventId
     * @param list<string> $expected
     */
    #[DataProvider('provideIndexedLocales')]
    public function testIndexesOnlyLocalesWithAListableUpcomingEvent(
        array $languagesByEventId,
        array $accessibleIds,
        ?array $allowedByEventId,
        array $expected,
    ): void {
        // Arrange
        $subject = $this->makeSubject($languagesByEventId, $accessibleIds, $allowedByEventId);

        // Act
        $result = $subject->indexedLocales();

        // Assert
        static::assertSame($expected, $result);
    }

    public static function provideIndexedLocales(): iterable
    {
        yield 'no upcoming event indexes nothing' => [[], [], null, []];
        yield 'a locale counts once an event has text in it' => [[1 => ['en', 'de']], [1], null, ['en', 'de']];
        yield 'an inaccessible event does not count' => [[1 => ['en'], 2 => ['fr']], [1], null, ['en']];
        yield 'a locale the event may not appear in does not count' => [[1 => ['en', 'fr']], [1], [1 => ['en']], ['en']];
        yield 'text in a disabled locale does not count' => [[1 => ['en', 'it']], [1], null, ['en']];
    }

    public function testVetoesTheCleanListInALocaleWithoutEvents(): void
    {
        // Arrange
        $subject = $this->makeSubject([1 => ['en']], [1], null);

        // Act
        $result = $subject->shouldNoindex($this->request('fr'));

        // Assert
        static::assertTrue($result);
    }

    public function testDefersOnTheCleanListInALocaleWithEvents(): void
    {
        // Arrange
        $subject = $this->makeSubject([1 => ['en']], [1], null);

        // Act
        $result = $subject->shouldNoindex($this->request('en'));

        // Assert
        static::assertFalse($result);
    }

    public function testDefersOnAFilteredView(): void
    {
        // Arrange
        $subject = $this->makeSubject([], [], null);

        // Act
        $result = $subject->shouldNoindex($this->request('fr', ['time' => 'past']));

        // Assert
        static::assertFalse($result);
    }

    public function testDefersOnAnotherRoute(): void
    {
        // Arrange
        $subject = $this->makeSubject([], [], null);

        // Act
        $result = $subject->shouldNoindex($this->request('fr', [], 'app_event_featured'));

        // Assert
        static::assertFalse($result);
    }

    public function testNarrowsTheHreflangClusterToIndexedLocales(): void
    {
        // Arrange
        $subject = $this->makeSubject([1 => ['en', 'de']], [1], null);
        $localeUrls = [
            'en' => 'https://example.com/en/events',
            'de' => 'https://example.com/de/events',
            'fr' => 'https://example.com/fr/events',
            AlternateLinkProviderInterface::X_DEFAULT => 'https://example.com/en/events',
        ];

        // Act
        $result = $subject->getAlternateLinks($localeUrls, $this->request('en'));

        // Assert
        static::assertSame(
            [
                'en' => 'https://example.com/en/events',
                'de' => 'https://example.com/de/events',
                AlternateLinkProviderInterface::X_DEFAULT => 'https://example.com/en/events',
            ],
            $result,
        );
    }

    public function testLeavesTheHreflangClusterOfAnEmptyListAlone(): void
    {
        // Arrange
        $subject = $this->makeSubject([1 => ['en']], [1], null);

        // Act
        $result = $subject->getAlternateLinks(['en' => 'https://example.com/en/events'], $this->request('fr'));

        // Assert
        static::assertNull($result);
    }

    /**
     * @param array<int, list<string>> $languagesByEventId
     * @param list<int> $accessibleIds
     * @param array<int, string[]>|null $allowedByEventId
     */
    private function makeSubject(array $languagesByEventId, array $accessibleIds, ?array $allowedByEventId): ListIndexing
    {
        $repository = $this->createStub(EventRepository::class);
        $repository->method('findUpcomingTranslationLanguages')->willReturn($languagesByEventId);

        $eventFilterService = $this->createStub(EventFilterService::class);
        $eventFilterService->method('getAccessibleEventIds')->willReturn($accessibleIds);

        $languageService = $this->createStub(LanguageService::class);
        $languageService->method('getFilteredEnabledCodes')->willReturn(self::ENABLED);

        $localeFilters = [];
        if ($allowedByEventId !== null) {
            $localeFilter = $this->createStub(SitemapEventLocaleFilterInterface::class);
            $localeFilter->method('getAllowedLocalesByEventId')->willReturn($allowedByEventId);
            $localeFilters[] = $localeFilter;
        }

        return new ListIndexing($repository, $eventFilterService, $languageService, $localeFilters);
    }

    /**
     * @param array<string, string> $query
     */
    private function request(string $locale, array $query = [], string $route = ListIndexing::LIST_ROUTE): Request
    {
        $request = new Request($query);
        $request->attributes->set('_route', $route);
        $request->setLocale($locale);

        return $request;
    }
}
