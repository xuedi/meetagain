<?php declare(strict_types=1);

namespace App\DateFormat;

enum TimeStyle: string
{
    case H24 = 'h24';
    case H12 = 'h12';

    public function pattern(): string
    {
        return match ($this) {
            self::H24 => 'HH:mm',
            self::H12 => 'hh:mm a',
        };
    }

    public function skeleton(): string
    {
        return match ($this) {
            self::H24 => 'HHmm',
            self::H12 => 'hhmma',
        };
    }

    public function pickerFormat(): string
    {
        return match ($this) {
            self::H24 => 'H:i',
            self::H12 => 'G:i K',
        };
    }

    public function placeholder(): string
    {
        return match ($this) {
            self::H24 => 'HH:MM',
            self::H12 => 'HH:MM AM',
        };
    }
}
