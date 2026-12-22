<?php declare(strict_types=1);

namespace Module\Acknowledgement\Internal\Comparison;

final readonly class BlockDiff
{
    /**
     * @param list<array{before: ?string, after: ?string, changed: bool}> $paragraphs
     */
    public function __construct(
        public Change $change,
        public string $type,
        public ?string $checksumBefore,
        public ?string $checksumAfter,
        public array $paragraphs,
    ) {}

    public function isTextTheSame(): bool
    {
        foreach ($this->paragraphs as $paragraph) {
            if ($paragraph['changed']) {
                return false;
            }
        }

        return true;
    }
}
