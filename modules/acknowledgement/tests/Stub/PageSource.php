<?php declare(strict_types=1);

namespace Module\Acknowledgement\Tests\Stub;

use Module\Acknowledgement\Contract\BlockContent;
use Module\Acknowledgement\Contract\LocaleContent;
use Module\Acknowledgement\Contract\PageContent;
use Module\Acknowledgement\Contract\PageReference;
use Module\Acknowledgement\Contract\PageSourceInterface;
use Override;

final class PageSource implements PageSourceInterface
{
    public const int PAGE = 900_001;

    /** @var array<int, PageContent> */
    public array $pages = [];

    public bool $isPublished = true;

    /**
     * @param array<string, list<string>> $texts
     */
    public function publish(array $texts, int $pageId = self::PAGE): void
    {
        $locales = [];
        foreach ($texts as $locale => $blocks) {
            $contents = [];
            foreach ($blocks as $text) {
                $contents[] = new BlockContent('Text', ['content' => $text], $text);
            }
            $locales[$locale] = new LocaleContent('Rules ' . $locale, $contents);
        }
        $this->pages[$pageId] = new PageContent($locales);
    }

    #[Override]
    public function pages(): array
    {
        return array_map($this->reference(...), array_keys($this->pages));
    }

    #[Override]
    public function find(int $pageId): ?PageReference
    {
        return isset($this->pages[$pageId]) ? $this->reference($pageId) : null;
    }

    #[Override]
    public function content(int $pageId): ?PageContent
    {
        return $this->pages[$pageId] ?? null;
    }

    #[Override]
    public function render(string $locale, array $blocks): string
    {
        $html = '';
        foreach ($blocks as $block) {
            $html .= sprintf('<div class="stub-block">%s</div>', $block->plainText);
        }

        return $html;
    }

    private function reference(int $pageId): PageReference
    {
        $titles = [];
        foreach ($this->pages[$pageId]->locales as $locale => $content) {
            $titles[$locale] = $content->title;
        }

        return new PageReference($pageId, 'rules-' . $pageId, $titles, $this->isPublished);
    }
}
