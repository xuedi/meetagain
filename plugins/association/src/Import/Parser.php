<?php declare(strict_types=1);

namespace Plugin\Association\Import;

use DateTimeImmutable;
use Plugin\Association\Entity\ExitReason;
use Symfony\Component\Clock\ClockInterface;

readonly class Parser
{
    private const string GERMAN_DATE = '/^(\d{1,2})\.(\d{1,2})\.(\d{4}|\d{2})(?:[ T].*)?$/';
    private const string ISO_DATE = '/^(\d{4})-(\d{1,2})-(\d{1,2})(?:[ T].*)?$/';
    private const array YES = ['ja', 'j', 'x', '1', 'true', 'wahr', 'yes', 'y', '✓', '✔'];
    private const array EXIT_REASONS = [
        'verstorben' => ExitReason::Deceased,
        'gestorben' => ExitReason::Deceased,
        'tod' => ExitReason::Deceased,
        'deceased' => ExitReason::Deceased,
        'died' => ExitReason::Deceased,
        'death' => ExitReason::Deceased,
        'ausschluss' => ExitReason::Expelled,
        'ausschluß' => ExitReason::Expelled,
        'ausgeschlossen' => ExitReason::Expelled,
        'expelled' => ExitReason::Expelled,
        'expulsion' => ExitReason::Expelled,
        'kündigung' => ExitReason::Notice,
        'gekündigt' => ExitReason::Notice,
        'austritt' => ExitReason::Notice,
        'notice' => ExitReason::Notice,
        'resign' => ExitReason::Notice,
    ];

    public function __construct(
        private ClockInterface $clock,
    ) {}

    public function text(string|DateTimeImmutable $cell): string
    {
        return $cell instanceof DateTimeImmutable ? $cell->format('d.m.Y') : $cell;
    }

    public function date(string|DateTimeImmutable $cell): ?DateTimeImmutable
    {
        if ($cell instanceof DateTimeImmutable) {
            return $cell->setTime(0, 0);
        }
        $parts = [];
        if (preg_match(self::GERMAN_DATE, $cell, $parts) === 1) {
            return $this->day($this->year($parts[3]), (int) $parts[2], (int) $parts[1]);
        }
        if (preg_match(self::ISO_DATE, $cell, $parts) === 1) {
            return $this->day((int) $parts[1], (int) $parts[2], (int) $parts[3]);
        }

        return null;
    }

    public function consent(string|DateTimeImmutable $cell): DateTimeImmutable|true|null
    {
        $date = $this->date($cell);
        if ($date !== null) {
            return $date;
        }

        $text = mb_strtolower(trim($this->text($cell)));

        return in_array($text, self::YES, true) ? true : null;
    }

    public function exitReason(string|DateTimeImmutable $cell): ?ExitReason
    {
        $text = mb_strtolower(trim($this->text($cell)));
        if ($text === '') {
            return null;
        }
        foreach (self::EXIT_REASONS as $word => $reason) {
            if (str_contains($text, $word)) {
                return $reason;
            }
        }

        return ExitReason::Other;
    }

    public function street(string $street, string $houseNumber): string
    {
        $street = trim($street);
        $houseNumber = trim($houseNumber);
        if ($houseNumber === '' || str_ends_with($street, ' ' . $houseNumber)) {
            return $street;
        }

        return trim($street . ' ' . $houseNumber);
    }

    /**
     * @return array{string, string} the first name, then the last name
     */
    public function fullName(string $name): array
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));
        if (str_contains($name, ',')) {
            [$last, $first] = array_map(trim(...), explode(',', $name, 2));

            return [$first, $last];
        }
        $space = mb_strrpos($name, ' ');
        if ($space === false) {
            return ['', $name];
        }

        return [mb_substr($name, 0, $space), mb_substr($name, $space + 1)];
    }

    private function year(string $digits): int
    {
        $year = (int) $digits;
        if (strlen($digits) === 4) {
            return $year;
        }
        $currentYear = (int) $this->clock->now()->format('Y');
        $year += intdiv($currentYear, 100) * 100;

        return $year > $currentYear ? $year - 100 : $year;
    }

    private function day(int $year, int $month, int $day): ?DateTimeImmutable
    {
        if (!checkdate($month, $day, $year)) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', sprintf('%04d-%02d-%02d', $year, $month, $day));

        return $date === false ? null : $date;
    }
}
