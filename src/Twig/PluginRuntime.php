<?php declare(strict_types=1);

namespace App\Twig;

use App\Entity\EventListItemTag;
use App\Entity\Link;
use App\Enum\WarmCacheType;
use App\Plugin;
use App\Publisher\CmsPage\NoteProviderInterface;
use App\Publisher\Footer\BarProviderInterface;
use App\Service\Config\PluginService;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Service\ResetInterface;
use Throwable;
use Twig\Environment;
use Twig\Extension\RuntimeExtensionInterface;

final class PluginRuntime implements RuntimeExtensionInterface, ResetInterface
{
    /**
     * @var array<int, list<EventListItemTag>>
     */
    private array $tagCache = [];

    public function __construct(
        #[AutowireIterator(Plugin::class)]
        private readonly iterable $plugins,
        private readonly PluginService $pluginService,
        private readonly Environment $twig,
        #[AutowireIterator(BarProviderInterface::class)]
        private readonly iterable $footerBarProviders,
        #[AutowireIterator(NoteProviderInterface::class)]
        private readonly iterable $cmsPageNoteProviders,
    ) {}

    public function getPluginsLinks(): array
    {
        $links = $this->collectFromPlugins(static fn(Plugin $p) => $p->getLinkCollection()->getNavLinks());

        usort($links, static fn(Link $a, Link $b) => $a->getPriority() <=> $b->getPriority());

        return $links;
    }

    public function getLeadingPluginLinks(): array
    {
        $links = $this->collectFromPlugins(static fn(Plugin $p) => $p->getLinkCollection()->getLeadingNavLinks());

        usort($links, static fn(Link $a, Link $b) => $a->getPriority() <=> $b->getPriority());

        return $links;
    }

    /**
     * @return list<string>
     */
    public function getPluginStylesheets(): array
    {
        return $this->collectFromPlugins(static fn(Plugin $plugin) => array_map(
            static fn(string $path) => 'plugins/' . $plugin->getPluginKey() . '/' . ltrim($path, '/'),
            $plugin->getStylesheets(),
        ));
    }

    /**
     * @return list<string>
     */
    public function getPluginJavascripts(): array
    {
        return $this->collectFromPlugins(static fn(Plugin $plugin) => array_map(
            static fn(string $path) => 'plugins/' . $plugin->getPluginKey() . '/' . ltrim($path, '/'),
            $plugin->getJavascripts(),
        ));
    }

    public function getPluginFooterAbout(): ?string
    {
        return $this->findFirstFromPlugins(static fn(Plugin $p) => $p->getFooterAbout());
    }

    public function getFooterBarHtml(): string
    {
        $fragments = [];
        foreach ($this->footerBarProviders as $provider) {
            $fragment = trim((string) $provider->getFooterBarHtml());
            if ($fragment !== '') {
                $fragments[] = $fragment;
            }
        }

        return implode("\n", $fragments);
    }

    public function getCmsPageNotesHtml(int $pageId, string $locale): string
    {
        $fragments = [];
        foreach ($this->cmsPageNoteProviders as $provider) {
            $fragment = trim((string) $provider->getNoteHtml($pageId, $locale));
            if ($fragment !== '') {
                $fragments[] = $fragment;
            }
        }

        return implode("\n", $fragments);
    }

    public function getPluginFooterLinks(string $column): array
    {
        return $this->collectFromPlugins(static fn(Plugin $p) => $p->getLinkCollection()->getFooterLinks($column));
    }

    public function getPluginProfileDropdownLinks(): array
    {
        $links = $this->collectFromPlugins(static fn(Plugin $p) => $p->getLinkCollection()->getProfileDropdownLinks());

        usort($links, static fn(Link $a, Link $b) => $a->getPriority() <=> $b->getPriority());

        return $links;
    }

    /**
     * @return list<Link>
     */
    public function getPluginProfileConfigLinks(): array
    {
        $links = $this->collectFromPlugins(static fn(Plugin $p) => $p->getLinkCollection()->getProfileConfigLinks());

        usort($links, static fn(Link $a, Link $b) => $a->getPriority() <=> $b->getPriority());

        return $links;
    }

    public function getPluginNavbarPillsHtml(): string
    {
        $fragments = $this->collectFromPlugins(static fn(Plugin $p) => $p->getLinkCollection()->getNavbarPillsHtml());

        return implode('', $fragments);
    }

    /**
     * @param array<int> $eventIds
     */
    public function warmEventListItemTags(array $eventIds): void
    {
        $enabledPlugins = $this->pluginService->getActiveList();

        foreach ($this->plugins as $plugin) {
            if (!in_array($plugin->getPluginKey(), $enabledPlugins, true)) {
                continue;
            }

            try {
                $plugin->warmCache(WarmCacheType::EventListItemTags, $eventIds);
            } catch (Throwable) {
                continue;
            }
        }
    }

    public function getEventListItemTags(int $eventId): string
    {
        if (isset($this->tagCache[$eventId])) {
            return $this->renderTags($this->tagCache[$eventId]);
        }
        $tags = $this->collectFromPlugins(static function (Plugin $plugin) use ($eventId) {
            $validTags = [];
            foreach ($plugin->getEventListItemTags($eventId) as $tag) {
                $validTags[] = $tag;
            }
            return $validTags;
        });

        $this->tagCache[$eventId] = $tags;

        return $this->renderTags($tags);
    }

    /**
     * @template T
     * @param callable(Plugin): (list<T>|null) $callback
     * @return list<T>
     */
    private function collectFromPlugins(callable $callback): array
    {
        $enabledPlugins = $this->pluginService->getActiveList();
        $results = [];

        foreach ($this->plugins as $plugin) {
            if (!in_array($plugin->getPluginKey(), $enabledPlugins, true)) {
                continue;
            }

            try {
                foreach ($callback($plugin) ?? [] as $item) {
                    $results[] = $item;
                }
            } catch (Throwable) {
                continue;
            }
        }

        return $results;
    }

    /**
     * @template T
     * @param callable(Plugin): ?T $callback
     * @return ?T
     */
    private function findFirstFromPlugins(callable $callback): mixed
    {
        $enabledPlugins = $this->pluginService->getActiveList();

        foreach ($this->plugins as $plugin) {
            if (!in_array($plugin->getPluginKey(), $enabledPlugins, true)) {
                continue;
            }

            try {
                $result = $callback($plugin);
                if ($result !== null) {
                    return $result;
                }
            } catch (Throwable) {
                continue;
            }
        }

        return null;
    }

    /**
     * @param list<EventListItemTag> $tags
     */
    private function renderTags(array $tags): string
    {
        if ($tags === []) {
            return '';
        }

        return $this->twig->render('_components/event_list_item_tags.html.twig', [
            'tags' => $tags,
        ]);
    }

    public function reset(): void
    {
        $this->tagCache = [];
    }
}
