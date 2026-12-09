<?php declare(strict_types=1);

namespace Plugin\Association\Sepa;

use DateTimeImmutable;
use Plugin\Association\Jurisdiction\NoticeCalendar;

final readonly class Scheme
{
    public const string CURRENCY = 'EUR';

    public const string RULEBOOK_VERSION = 'EPC016-06 2025 1.2';

    public const int PRE_NOTIFICATION_DAYS = 14;

    public const int MANDATE_LAPSE_MONTHS = 36;

    public const int MANDATE_RETENTION_MONTHS = 14;

    public const int REFERENCE_LENGTH = 35;

    public const array UNUSABLE_REASONS = ['AC01', 'AC04', 'MD01', 'MD07'];

    private const array EEA = [
        'AT',
        'BE',
        'BG',
        'CY',
        'CZ',
        'DE',
        'DK',
        'EE',
        'ES',
        'FI',
        'FR',
        'GR',
        'HR',
        'HU',
        'IE',
        'IS',
        'IT',
        'LI',
        'LT',
        'LU',
        'LV',
        'MT',
        'NL',
        'NO',
        'PL',
        'PT',
        'RO',
        'SE',
        'SI',
        'SK',
    ];

    private const string REFERENCE_PATTERN = "/^[A-Za-z0-9+?\\/\\-:().,']{1,35}$/";

    public function __construct(
        private NoticeCalendar $calendar,
    ) {}

    public function lapsesAfter(DateTimeImmutable $lastUseOrSigning): DateTimeImmutable
    {
        return $this->calendar->addMonths($lastUseOrSigning->setTime(0, 0), self::MANDATE_LAPSE_MONTHS);
    }

    public function retainedUntil(DateTimeImmutable $lastUse): DateTimeImmutable
    {
        return $this->calendar->addMonths($lastUse->setTime(0, 0), self::MANDATE_RETENTION_MONTHS);
    }

    public function makesUnusable(string $reasonCode): bool
    {
        return in_array(strtoupper($reasonCode), self::UNUSABLE_REASONS, true);
    }

    public function isEea(string $country): bool
    {
        return in_array(strtoupper($country), self::EEA, true);
    }

    public function isReference(string $reference): bool
    {
        return preg_match(self::REFERENCE_PATTERN, $reference) === 1;
    }

    public function isCreditorId(string $creditorId): bool
    {
        $creditorId = strtoupper(str_replace(' ', '', $creditorId));
        if (preg_match('/^[A-Z]{2}[0-9]{2}[A-Z0-9]{3}[A-Z0-9]{1,28}$/', $creditorId) !== 1) {
            return false;
        }
        $national = substr($creditorId, 7);
        $rearranged = $national . substr($creditorId, 0, 4);

        return $this->mod97($this->digits($rearranged)) === 1;
    }

    private function digits(string $value): string
    {
        $digits = '';
        foreach (str_split($value) as $character) {
            $digits .= ctype_alpha($character) ? (string) (ord($character) - 55) : $character;
        }

        return $digits;
    }

    private function mod97(string $digits): int
    {
        $remainder = 0;
        foreach (str_split($digits, 7) as $chunk) {
            $remainder = (int) ($remainder . $chunk) % 97;
        }

        return $remainder;
    }
}
