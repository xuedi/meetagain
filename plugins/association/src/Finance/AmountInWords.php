<?php declare(strict_types=1);

namespace Plugin\Association\Finance;

use NumberFormatter;

final readonly class AmountInWords
{
    private const string SOFT_HYPHEN = "\u{00AD}";

    public function german(int $minorUnits): string
    {
        $euros = intdiv(abs($minorUnits), 100);
        $cents = abs($minorUnits) % 100;
        $parts = [];
        if ($euros > 0 || $cents === 0) {
            $parts[] = $this->words($euros) . ' Euro';
        }
        if ($cents > 0) {
            $parts[] = $this->words($cents) . ' Cent';
        }

        return implode(' ', $parts);
    }

    private function words(int $number): string
    {
        $formatter = new NumberFormatter('de', NumberFormatter::SPELLOUT);
        $words = str_replace(self::SOFT_HYPHEN, '', (string) $formatter->format($number));

        return str_ends_with($words, 'eins') ? substr($words, 0, -1) : $words;
    }
}
