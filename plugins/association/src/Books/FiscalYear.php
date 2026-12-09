<?php declare(strict_types=1);

namespace Plugin\Association\Books;

use DateTimeImmutable;

final readonly class FiscalYear
{
    public function __construct(
        public DateTimeImmutable $start,
        public DateTimeImmutable $end,
    ) {}

    public static function containing(DateTimeImmutable $day, int $startMonth, int $startDay): self
    {
        $day = $day->setTime(0, 0);
        $year = (int) $day->format('Y');
        $start = $day->setDate($year, $startMonth, $startDay);
        if ($start > $day) {
            $start = $start->setDate($year - 1, $startMonth, $startDay);
        }

        return new self($start, $start->modify('+1 year')->modify('-1 day'));
    }

    public function label(): string
    {
        $startYear = $this->start->format('Y');
        $endYear = $this->end->format('Y');

        return $startYear === $endYear ? $startYear : sprintf('%s/%s', $startYear, substr($endYear, 2));
    }

    public function contains(DateTimeImmutable $day): bool
    {
        $day = $day->setTime(0, 0);

        return $day >= $this->start && $day <= $this->end;
    }

    public function previous(): self
    {
        return new self($this->start->modify('-1 year'), $this->start->modify('-1 day'));
    }
}
