<?php declare(strict_types=1);

namespace App\Event;

use App\Filter\Event\EventFilterService;
use App\Filter\Sitemap\SitemapEventLocaleFilterInterface;
use App\Publisher\AlternateLinks\AlternateLinkProviderInterface;
use App\Publisher\Noindex\NoindexProviderInterface;
use App\Repository\EventRepository;
use App\Service\Config\LanguageService;
use Override;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Service\ResetInterface;

final class ListIndexing implements NoindexProviderInterface, AlternateLinkProviderInterface, ResetInterface
{
    public const string LIST_ROUTE = 'app_event';

    /** @var list<string>|null */
    private ?array $indexedLocales = null;

    /**
     * @param iterable<SitemapEventLocaleFilterInterface> $eventLocaleFilters
     */
    public function __construct(
        private readonly EventRepository $eventRepository,
        private readonly EventFilterService $eventFilterService,
        private readonly LanguageService $languageService,
        #[AutowireIterator(SitemapEventLocaleFilterInterface::class)]
        private readonly iterable $eventLocaleFilters = [],
    ) {}

    /**
     * @return list<string>
     */
    public function indexedLocales(): array
    {
        return $this->indexedLocales ??= $this->resolveIndexedLocales();
    }

    public function isIndexed(string $locale): bool
    {
        return in_array($locale, $this->indexedLocales(), true);
    }

    /**
     * @param int[] $eventIds
     * @return array<int, string[]> eventId => allowed locales (only for restricted events)
     */
    public function allowedLocalesByEventId(array $eventIds): array
    {
        $result = [];
        foreach ($this->eventLocaleFilters as $filter) {
            $filterResult = $filter->getAllowedLocalesByEventId($eventIds);
            if ($filterResult === null) {
                continue;
            }
            foreach ($filterResult as $eventId => $locales) {
                $result[(int) $eventId] = isset($result[$eventId]) ? array_values(array_intersect($result[$eventId], $locales)) : $locales;
            }
        }

        return $result;
    }

    #[Override]
    public function shouldNoindex(Request $request): bool
    {
        if (!$this->isCleanList($request)) {
            return false;
        }

        return !$this->isIndexed($request->getLocale());
    }

    #[Override]
    public function getAlternateLinks(array $localeUrls, Request $request): ?array
    {
        if ($request->attributes->get('_route') !== self::LIST_ROUTE || !$this->isIndexed($request->getLocale())) {
            return null;
        }

        $kept = [];
        foreach ($localeUrls as $locale => $url) {
            if ($locale === self::X_DEFAULT || $this->isIndexed($locale)) {
                $kept[$locale] = $url;
            }
        }

        return $kept;
    }

    public function isCleanList(Request $request): bool
    {
        return $request->attributes->get('_route') === self::LIST_ROUTE && $request->query->count() === 0;
    }

    #[Override]
    public function reset(): void
    {
        $this->indexedLocales = null;
    }

    /**
     * @return list<string>
     */
    private function resolveIndexedLocales(): array
    {
        $languagesByEventId = $this->eventRepository->findUpcomingTranslationLanguages();
        $accessibleIds = $this->eventFilterService->getAccessibleEventIds(array_keys($languagesByEventId));
        $allowedByEventId = $this->allowedLocalesByEventId($accessibleIds);

        $listed = [];
        foreach ($accessibleIds as $eventId) {
            $locales = $languagesByEventId[$eventId] ?? [];
            if (isset($allowedByEventId[$eventId])) {
                $locales = array_intersect($locales, $allowedByEventId[$eventId]);
            }
            foreach ($locales as $locale) {
                $listed[$locale] = true;
            }
        }

        $indexed = [];
        foreach ($this->languageService->getFilteredEnabledCodes() as $locale) {
            if (isset($listed[$locale])) {
                $indexed[] = $locale;
            }
        }

        return $indexed;
    }
}
