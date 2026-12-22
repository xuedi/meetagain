<?php declare(strict_types=1);

namespace Module\Acknowledgement\Contract;

final readonly class PageReference
{
    /**
     * @param array<string, string> $titles
     */
    public function __construct(
        public int $id,
        public string $slug,
        public array $titles,
        public bool $isPublished,
    ) {}

    public function title(string $locale): string
    {
        $title = $this->titles[$locale] ?? $this->titles['en'] ?? '';

        return $title === '' ? $this->slug : $title;
    }
}
