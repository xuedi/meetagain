<?php declare(strict_types=1);

namespace Module\Acknowledgement\Internal\Comparison;

final readonly class LocaleDiff
{
    /**
     * @param list<BlockDiff> $blocks
     */
    public function __construct(
        public Change $change,
        public string $titleBefore,
        public string $titleAfter,
        public array $blocks,
    ) {}
}
