<?php declare(strict_types=1);

namespace App\DateFormat;

use DateTimeInterface;
use DateTimeZone;
use IntlDateFormatter;
use IntlDatePatternGenerator;

final readonly class Styles
{
    public function __construct(
        public DateStyle $date = DateStyle::Iso,
        public TimeStyle $time = TimeStyle::H24,
    ) {}

    public function pattern(Kind $kind, string $locale): string
    {
        $written = $kind === Kind::DateTime && $this->date === DateStyle::Written;
        if ($written) {
            $skeleton = DateStyle::WRITTEN_SKELETON . $this->time->skeleton();

            return (string) new IntlDatePatternGenerator($locale)->getBestPattern($skeleton);
        }

        return match ($kind) {
            Kind::Date => $this->date->pattern($locale),
            Kind::Time => $this->time->pattern(),
            Kind::DateTime => $this->date->pattern($locale) . ' ' . $this->time->pattern(),
        };
    }

    public function pickerFormat(Kind $kind): string
    {
        return match ($kind) {
            Kind::Date => $this->date->pickerFormat(),
            Kind::Time => $this->time->pickerFormat(),
            Kind::DateTime => $this->date->pickerFormat() . ' ' . $this->time->pickerFormat(),
        };
    }

    public function placeholder(Kind $kind): string
    {
        return match ($kind) {
            Kind::Date => $this->date->placeholder(),
            Kind::Time => $this->time->placeholder(),
            Kind::DateTime => $this->date->placeholder() . ' ' . $this->time->placeholder(),
        };
    }

    public function format(DateTimeInterface $date, Kind $kind, string $locale, ?DateTimeZone $timezone = null): string
    {
        $zone = $timezone ?? $date->getTimezone();
        $formatter = new IntlDateFormatter(
            $locale,
            IntlDateFormatter::NONE,
            IntlDateFormatter::NONE,
            $zone,
            IntlDateFormatter::GREGORIAN,
            $this->pattern($kind, $locale),
        );

        return (string) $formatter->format($date);
    }

    public function key(): string
    {
        return $this->date->value . '.' . $this->time->value;
    }
}
