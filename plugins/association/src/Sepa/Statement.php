<?php declare(strict_types=1);

namespace Plugin\Association\Sepa;

use DateTimeImmutable;

final readonly class Statement
{
    /**
     * @param list<StatementLine> $lines
     */
    public function __construct(
        public string $format,
        public string $account,
        public ?DateTimeImmutable $fromOn,
        public ?DateTimeImmutable $toOn,
        public array $lines,
    ) {}
}
