<?php declare(strict_types=1);

namespace Module\Acknowledgement\Contract;

final readonly class PageContent
{
    /**
     * @param array<string, LocaleContent> $locales
     */
    public function __construct(
        public array $locales,
    ) {}
}
