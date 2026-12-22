<?php declare(strict_types=1);

namespace App\Service\Seo;

use App\Filter\Sitemap\SitemapUrlFilterInterface;
use App\Publisher\Sitemap\SitemapPublisherInterface;
use App\Publisher\Sitemap\SitemapUrl;
use App\Service\Config\LanguageTags;
use Symfony\Component\Cache\Adapter\NullAdapter;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

final readonly class SitemapService
{
    public const int CACHE_TTL_SECONDS = 21600;

    /**
     * @param iterable<SitemapPublisherInterface> $publishers
     * @param iterable<SitemapUrlFilterInterface> $urlFilters
     */
    public function __construct(
        #[AutowireIterator(SitemapPublisherInterface::class)]
        private iterable $publishers,
        #[AutowireIterator(SitemapUrlFilterInterface::class)]
        private iterable $urlFilters = [],
        #[Autowire(service: 'cache.sitemap')]
        private CacheInterface $cache = new NullAdapter(),
        private LanguageTags $languageTags = new LanguageTags(),
    ) {}

    /**
     * @return array<SitemapUrl>
     */
    public function getUrls(): array
    {
        $publishers = iterator_to_array($this->publishers, false);

        usort($publishers, static fn(SitemapPublisherInterface $a, SitemapPublisherInterface $b): int => $b->getPriority() <=> $a->getPriority());

        $urls = [];
        foreach ($publishers as $publisher) {
            foreach ($publisher->getSitemapUrls() as $url) {
                if (isset($urls[$url->loc]) || !$this->isListed($url)) {
                    continue;
                }

                $urls[$url->loc] = $url;
            }
        }

        return array_values($urls);
    }

    private function isListed(SitemapUrl $url): bool
    {
        foreach ($this->urlFilters as $filter) {
            if (!$filter->isListed($url)) {
                return false;
            }
        }

        return true;
    }

    public function renderCachedXml(string $host): string
    {
        return $this->cache->get(sprintf('sitemap.%s', hash('xxh128', $host)), function (ItemInterface $item): string {
            $item->expiresAfter(self::CACHE_TTL_SECONDS);

            return $this->renderXml();
        });
    }

    public function renderXml(): string
    {
        $urls = $this->getUrls();
        $hasAlternates = false;
        foreach ($urls as $url) {
            if ($url->alternates === []) {
                continue;
            }

            $hasAlternates = true;
            break;
        }

        $xmlns = 'xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"';
        if ($hasAlternates) {
            $xmlns .= ' xmlns:xhtml="http://www.w3.org/1999/xhtml"';
        }

        $lines = [];
        $lines[] = '<?xml version="1.0" encoding="UTF-8"?>';
        $lines[] = '<urlset ' . $xmlns . '>';

        foreach ($urls as $url) {
            $lines[] = $this->renderUrl($url);
        }

        $lines[] = '</urlset>';

        return implode("\n", $lines) . "\n";
    }

    private function renderUrl(SitemapUrl $url): string
    {
        $parts = ['  <url>'];
        $parts[] = '    <loc>' . $this->escape($url->loc) . '</loc>';

        if ($url->lastmod !== null) {
            $parts[] = '    <lastmod>' . $url->lastmod->format('Y-m-d') . '</lastmod>';
        }

        if ($url->changefreq !== null) {
            $parts[] = '    <changefreq>' . $this->escape($url->changefreq) . '</changefreq>';
        }

        if ($url->priority !== null) {
            $parts[] = '    <priority>' . number_format($url->priority, 1, '.', '') . '</priority>';
        }

        foreach ($url->alternates as $locale => $href) {
            $parts[] = sprintf(
                '    <xhtml:link rel="alternate" hreflang="%s" href="%s"/>',
                $this->escape($this->languageTags->standardTag($locale)),
                $this->escape($href),
            );
        }

        $parts[] = '  </url>';

        return implode("\n", $parts);
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
