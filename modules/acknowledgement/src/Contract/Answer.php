<?php declare(strict_types=1);

namespace Module\Acknowledgement\Contract;

use DateTimeImmutable;

final readonly class Answer
{
    public function __construct(
        public int $pageId,
        public int $versionNumber,
        public Outcome $outcome,
        public DateTimeImmutable $recordedAt,
    ) {}
}
