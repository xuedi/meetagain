<?php declare(strict_types=1);

namespace Module\Email\Contract;

use DateTimeImmutable;

final readonly class DateValue
{
    private function __construct(
        public DateTimeImmutable $value,
        public DateKind $kind,
    ) {}

    public static function date(DateTimeImmutable $value): self
    {
        return new self($value, DateKind::Date);
    }

    public static function dateTime(DateTimeImmutable $value): self
    {
        return new self($value, DateKind::DateTime);
    }

    public static function time(DateTimeImmutable $value): self
    {
        return new self($value, DateKind::Time);
    }
}
