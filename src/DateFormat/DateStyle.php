<?php declare(strict_types=1);

namespace App\DateFormat;

use IntlDatePatternGenerator;

enum DateStyle: string
{
    case Iso = 'iso';
    case Dotted = 'dotted';
    case SlashDayFirst = 'slash_day_first';
    case SlashMonthFirst = 'slash_month_first';
    case Long = 'long';
    case Written = 'written';

    public const string WRITTEN_SKELETON = 'yMMMMd';

    public function pattern(string $locale): string
    {
        return match ($this) {
            self::Written => (string) new IntlDatePatternGenerator($locale)->getBestPattern(self::WRITTEN_SKELETON),
            self::Iso => 'yyyy-MM-dd',
            self::Dotted => 'dd.MM.yyyy',
            self::SlashDayFirst => 'dd/MM/yyyy',
            self::SlashMonthFirst => 'MM/dd/yyyy',
            self::Long => 'd. MMMM yyyy',
        };
    }

    public function pickerFormat(): string
    {
        return match ($this) {
            self::Iso => 'Y-m-d',
            self::Dotted => 'd.m.Y',
            self::SlashDayFirst => 'd/m/Y',
            self::SlashMonthFirst => 'm/d/Y',
            self::Long => 'j. F Y',
            self::Written => 'F j, Y',
        };
    }

    public function placeholder(): string
    {
        return match ($this) {
            self::Iso => 'YYYY-MM-DD',
            self::Dotted => 'DD.MM.YYYY',
            self::SlashDayFirst => 'DD/MM/YYYY',
            self::SlashMonthFirst => 'MM/DD/YYYY',
            self::Long => 'D. MMMM YYYY',
            self::Written => 'MMMM D, YYYY',
        };
    }
}
