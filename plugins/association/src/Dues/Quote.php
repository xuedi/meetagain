<?php declare(strict_types=1);

namespace Plugin\Association\Dues;

use Plugin\Association\Entity\DuesRate;

final readonly class Quote
{
    public function __construct(
        public ?DuesRate $rate,
        public ?int $age,
        public int $months,
        public int $periodMonths,
        public int $amount,
    ) {}

    public function hasRate(): bool
    {
        return $this->rate !== null;
    }
}
