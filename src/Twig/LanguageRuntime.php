<?php declare(strict_types=1);

namespace App\Twig;

use App\Entity\User;
use App\Filter\Language\AlternateLinkFilterInterface;
use App\Publisher\AlternateLinks\AlternateLinkProviderInterface;
use App\Service\Config\LanguageService;
use App\Service\Config\LanguageTags;
use App\Service\Seo\UrlOwnerService;
use Exception;
use RuntimeException;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\RouterInterface;
use Twig\Extension\RuntimeExtensionInterface;

final readonly class LanguageRuntime implements RuntimeExtensionInterface
{
    /**
     * @param iterable<AlternateLinkFilterInterface>   $alternateLinkFilters
     * @param iterable<AlternateLinkProviderInterface> $alternateLinkProviders
     */
    public function __construct(
        private LanguageService $languageService,
        private RequestStack $requestStack,
        private RouterInterface $router,
        private UrlOwnerService $urlOwnerService,
        private LanguageTags $languageTags,
        private Security $security,
        #[AutowireIterator(AlternateLinkFilterInterface::class)]
        private iterable $alternateLinkFilters = [],
        #[AutowireIterator(AlternateLinkProviderInterface::class)]
        private iterable $alternateLinkProviders = [],
    ) {}

    /** @return list<string> */
    public function getEnabledLocales(): array
    {
        return $this->languageService->getFilteredEnabledCodes();
    }

    /** @return list<string> */
    public function getAdminLanguageCodes(): array
    {
        return $this->languageService->getAdminFilteredEnabledCodes();
    }

    public function getFlag(string $code): string
    {
        $user = $this->security->getUser();
        $country = $user instanceof User ? $user->getLanguageFlag($code) : null;
        if ($country === null || !in_array($country, $this->languageTags->flagCountries($code), true)) {
            return $code;
        }

        return 'country/' . $country;
    }

    public function getStandardTag(string $code): string
    {
        return $this->languageTags->standardTag($code);
    }

    public function getCurrentLocale(): string
    {
        return $this->requestStack->getCurrentRequest()?->getLocale() ?? throw new RuntimeException('Could not get current locale');
    }

    public function getLanguageSwitcherOptions(): array
    {
        $request = $this->requestStack->getCurrentRequest();
        if (!$request instanceof Request) {
            return [];
        }

        $currentUri = $request->getRequestUri();
        if (str_starts_with($currentUri, '/_profiler')) {
            return [];
        }

        $allAltLangList = $this->languageService->getAltLangList($request->getLocale(), $currentUri);
        $supportedAltLangList = $this->applyAlternateLinkFilters($allAltLangList, $request);
        $supportedLocaleCodes = array_keys($supportedAltLangList);
        $supportedLocales = array_flip($supportedLocaleCodes);
        $host = $request->getSchemeAndHttpHost();

        $result = [];
        foreach ($allAltLangList as $locale => $path) {
            $result[$locale] = $host . (isset($supportedLocales[$locale]) ? $path : '/' . $locale . '/');
        }

        return $result;
    }

    public function getHreflangLanguageCodes(): array
    {
        $request = $this->requestStack->getCurrentRequest();
        if (!$request instanceof Request) {
            return [];
        }

        $currentUri = $request->getRequestUri();
        if (str_starts_with($currentUri, '/_profiler')) {
            return [];
        }

        // The language switcher lists the other languages; an hreflang cluster must also name the
        // page itself, otherwise search engines discard the whole cluster.
        $altLangList = $this->languageService->getAltLangList($request->getLocale(), $currentUri);
        $altLangList[$request->getLocale()] = $this->languageService->replaceUriLanguageCode($currentUri, $request->getLocale());

        $host = $this->urlOwnerService->getOwnerHostForRequest($request);
        $localeUrls = array_map(static fn(string $path) => $host . $path, $altLangList);

        foreach ($this->alternateLinkProviders as $provider) {
            $provided = $provider->getAlternateLinks($localeUrls, $request);
            if ($provided !== null) {
                $localeUrls = $provided;
                break;
            }
        }

        return $this->applyAlternateLinkFilters($localeUrls, $request);
    }

    public function routeExists(string $name): bool
    {
        try {
            $this->router->generate($name);

            return true;
        } catch (RouteNotFoundException) {
            return false;
        } catch (Exception) {
            return true;
        }
    }

    /**
     * @param array<string, string> $altLangList locale => path
     * @return array<string, string>
     */
    private function applyAlternateLinkFilters(array $altLangList, Request $request): array
    {
        foreach ($this->alternateLinkFilters as $filter) {
            $allowed = $filter->getAllowedAlternateLocaleCodes($request);
            if ($allowed !== null) {
                $allowedKeys = array_flip([...$allowed, AlternateLinkProviderInterface::X_DEFAULT]);
                $altLangList = array_intersect_key($altLangList, $allowedKeys);
            }
        }

        return $altLangList;
    }
}
