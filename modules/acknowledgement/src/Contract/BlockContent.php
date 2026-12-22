<?php declare(strict_types=1);

namespace Module\Acknowledgement\Contract;

final readonly class BlockContent
{
    /**
     * @param array<array-key, mixed> $payload
     */
    public function __construct(
        public string $type,
        public array $payload,
        public string $plainText,
    ) {}
}
