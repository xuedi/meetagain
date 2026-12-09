<?php declare(strict_types=1);

namespace Plugin\Association\Dues;

use DateTimeImmutable;

final readonly class Period
{
    public function __construct(
        public DateTimeImmutable $start,
        public DateTimeImmutable $end,
    ) {}

    public function key(): string
    {
        return $this->start->format('Y-m-d');
    }

    public function contains(DateTimeImmutable $day): bool
    {
        $date = $day->format('Y-m-d');

        return $date >= $this->start->format('Y-m-d') && $date <= $this->end->format('Y-m-d');
    }
}
