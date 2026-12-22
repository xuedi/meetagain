<?php declare(strict_types=1);

namespace Module\Acknowledgement\Internal\Comparison;

use Module\Acknowledgement\Contract\BlockContent;
use Module\Acknowledgement\Contract\LocaleContent;
use Module\Acknowledgement\Contract\PageContent;
use Module\Acknowledgement\Internal\Checksums;

final readonly class Comparator
{
    public function __construct(
        private Checksums $checksums,
        private Alignment $alignment,
    ) {}

    /**
     * @return array<string, LocaleDiff>
     */
    public function compare(?PageContent $before, ?PageContent $after): array
    {
        $localesBefore = $before->locales ?? [];
        $localesAfter = $after->locales ?? [];
        $locales = array_keys([...$localesBefore, ...$localesAfter]);
        sort($locales);

        $diffs = [];
        foreach ($locales as $locale) {
            $diffs[$locale] = $this->compareLocale($localesBefore[$locale] ?? null, $localesAfter[$locale] ?? null);
        }

        return $diffs;
    }

    public function compareLocale(?LocaleContent $before, ?LocaleContent $after): LocaleDiff
    {
        $blocksBefore = $before->blocks ?? [];
        $blocksAfter = $after->blocks ?? [];
        $pairs = $this->alignment->pairs(
            array_map($this->checksums->ofBlockAnywhere(...), $blocksBefore),
            array_map($this->checksums->ofBlockAnywhere(...), $blocksAfter),
        );

        $blocks = [];
        foreach ($pairs as [$positionBefore, $positionAfter]) {
            $blockBefore = $positionBefore === null ? null : $blocksBefore[$positionBefore];
            $blockAfter = $positionAfter === null ? null : $blocksAfter[$positionAfter];
            if ($blockBefore !== null && $blockAfter !== null && $blockBefore->type !== $blockAfter->type) {
                $blocks[] = $this->compareBlock($blockBefore, null, $positionBefore, null);
                $blocks[] = $this->compareBlock(null, $blockAfter, null, $positionAfter);
                continue;
            }
            $blocks[] = $this->compareBlock($blockBefore, $blockAfter, $positionBefore, $positionAfter);
        }

        return new LocaleDiff($this->localeChange($before, $after), $before->title ?? '', $after->title ?? '', $blocks);
    }

    private function localeChange(?LocaleContent $before, ?LocaleContent $after): Change
    {
        if ($before === null) {
            return Change::Added;
        }
        if ($after === null) {
            return Change::Removed;
        }

        return $this->checksums->ofLocale($before) === $this->checksums->ofLocale($after) ? Change::Unchanged : Change::Changed;
    }

    private function compareBlock(?BlockContent $before, ?BlockContent $after, ?int $positionBefore, ?int $positionAfter): BlockDiff
    {
        return new BlockDiff(
            $this->blockChange($before, $after),
            $after->type ?? $before->type ?? '',
            $before === null ? null : $this->checksums->ofBlock((int) $positionBefore, $before),
            $after === null ? null : $this->checksums->ofBlock((int) $positionAfter, $after),
            $this->paragraphs($before->plainText ?? '', $after->plainText ?? ''),
        );
    }

    private function blockChange(?BlockContent $before, ?BlockContent $after): Change
    {
        if ($before === null) {
            return Change::Added;
        }
        if ($after === null) {
            return Change::Removed;
        }

        return $this->checksums->ofBlockAnywhere($before) === $this->checksums->ofBlockAnywhere($after) ? Change::Unchanged : Change::Changed;
    }

    /**
     * @return list<array{before: ?string, after: ?string, changed: bool}>
     */
    private function paragraphs(string $before, string $after): array
    {
        $paragraphsBefore = $this->split($before);
        $paragraphsAfter = $this->split($after);

        $paragraphs = [];
        foreach ($this->alignment->pairs($paragraphsBefore, $paragraphsAfter) as [$indexBefore, $indexAfter]) {
            $textBefore = $indexBefore === null ? null : $paragraphsBefore[$indexBefore];
            $textAfter = $indexAfter === null ? null : $paragraphsAfter[$indexAfter];
            $paragraphs[] = ['before' => $textBefore, 'after' => $textAfter, 'changed' => $textBefore !== $textAfter];
        }

        return $paragraphs;
    }

    /**
     * @return list<string>
     */
    private function split(string $text): array
    {
        $parts = preg_split('/\n{2,}/', trim($text));

        return $parts === false || $parts === [''] ? [] : $parts;
    }
}
