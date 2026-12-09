<?php declare(strict_types=1);

namespace Plugin\Association\Jurisdiction;

use DateTimeImmutable;

final readonly class LegalValue
{
    public function __construct(
        public string $key,
        public DateTimeImmutable $validFrom,
        public int $value,
        public LegalUnit $unit,
        public bool $stored = false,
    ) {}

    public static function money(string $key, string $validFrom, int $minorUnits): self
    {
        return new self($key, new DateTimeImmutable($validFrom), $minorUnits, LegalUnit::Money);
    }

    public static function years(string $key, string $validFrom, int $years): self
    {
        return new self($key, new DateTimeImmutable($validFrom), $years, LegalUnit::Years);
    }
}
