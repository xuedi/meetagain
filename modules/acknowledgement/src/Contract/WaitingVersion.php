<?php declare(strict_types=1);

namespace Module\Acknowledgement\Contract;

final readonly class WaitingVersion
{
    public function __construct(
        public int $versionId,
        public int $pageId,
        public int $number,
    ) {}
}
