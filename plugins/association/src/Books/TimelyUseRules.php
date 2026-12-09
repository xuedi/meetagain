<?php declare(strict_types=1);

namespace Plugin\Association\Books;

final readonly class TimelyUseRules
{
    /**
     * @param list<string> $reserveKinds
     */
    public function __construct(
        public string $thresholdKey,
        public int $spendingYears,
        public array $reserveKinds,
        public string $freeReserveKind,
        public int $freeReserveAssetDivisor,
        public int $freeReserveOtherPercent,
    ) {}
}
