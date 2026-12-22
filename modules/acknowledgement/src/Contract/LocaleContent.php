<?php declare(strict_types=1);

namespace Module\Acknowledgement\Contract;

final readonly class LocaleContent
{
    /**
     * @param list<BlockContent> $blocks
     */
    public function __construct(
        public string $title,
        public array $blocks,
    ) {}
}
