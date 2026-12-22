<?php declare(strict_types=1);

namespace Module\Acknowledgement\Internal;

use Module\Acknowledgement\Contract\BlockContent;
use Module\Acknowledgement\Contract\LocaleContent;
use Module\Acknowledgement\Contract\PageContent;

final readonly class Checksums
{
    public function ofPage(PageContent $content): string
    {
        $locales = [];
        foreach ($content->locales as $locale => $localeContent) {
            $locales[$locale] = $this->ofLocale($localeContent);
        }

        return $this->hash($locales);
    }

    public function ofLocale(LocaleContent $content): string
    {
        $blocks = [];
        foreach ($content->blocks as $position => $block) {
            $blocks[] = $this->ofBlock($position, $block);
        }

        return $this->hash(['title' => $content->title, 'blocks' => $blocks]);
    }

    public function ofBlock(int $position, BlockContent $block): string
    {
        return $this->hash(['position' => $position, 'type' => $block->type, 'payload' => $block->payload]);
    }

    public function ofBlockAnywhere(BlockContent $block): string
    {
        return $this->hash(['type' => $block->type, 'payload' => $block->payload]);
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private function hash(array $data): string
    {
        $flags = JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

        return hash('sha256', json_encode($this->sorted($data), $flags));
    }

    /**
     * @param  array<array-key, mixed> $data
     * @return array<array-key, mixed>
     */
    private function sorted(array $data): array
    {
        $isList = array_is_list($data);
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->sorted($value);
            }
            if (!$isList && in_array($data[$key], [null, false, '', []], true)) {
                unset($data[$key]);
            }
        }
        if (!$isList) {
            ksort($data, SORT_STRING);
        }

        return $data;
    }
}
