<?php declare(strict_types=1);

namespace Module\Task\Contract;

use DateTimeImmutable;

final readonly class Pace
{
    /** @param list<int> $minutes */
    public function __construct(
        public array $minutes,
    ) {}

    /** @param list<DateTimeImmutable> $starts */
    public function next(array $starts, DateTimeImmutable $after): ?DateTimeImmutable
    {
        $next = null;
        foreach ($starts as $start) {
            $step = $this->stepAfter($start, $after);
            if ($step !== null && ($next === null || $step < $next)) {
                $next = $step;
            }
        }

        return $next;
    }

    private function stepAfter(DateTimeImmutable $start, DateTimeImmutable $after): ?DateTimeImmutable
    {
        foreach ($this->minutes as $minutes) {
            $step = $start->modify(sprintf('+%d minutes', $minutes));
            if ($step > $after) {
                return $step;
            }
        }

        return null;
    }
}
