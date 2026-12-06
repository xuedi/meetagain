<?php declare(strict_types=1);

namespace Module\Email\Contract;

final readonly class DateText
{
    /**
     * @param array<string, DateValue> $dates
     */
    public function __construct(
        public string $text,
        public array $dates,
    ) {}
}
