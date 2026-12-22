<?php declare(strict_types=1);

namespace Module\Acknowledgement\Contract;

/**
 * Reads the pages the module watches. A page that no longer exists is null, never an error.
 */
interface PageSourceInterface
{
    /**
     * @return list<PageReference>
     */
    public function pages(): array;

    public function find(int $pageId): ?PageReference;

    public function content(int $pageId): ?PageContent;

    /**
     * Renders stored blocks to HTML the way the live page renders its own.
     *
     * @param list<BlockContent> $blocks
     */
    public function render(string $locale, array $blocks): string;
}
