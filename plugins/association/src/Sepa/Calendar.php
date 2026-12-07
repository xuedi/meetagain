<?php declare(strict_types=1);

namespace Plugin\Association\Sepa;

use DateTimeImmutable;

final readonly class Calendar
{
    private const array FIXED_HOLIDAYS = ['01-01', '05-01', '12-25', '12-26'];

    public function isBusinessDay(DateTimeImmutable $day): bool
    {
        if ((int) $day->format('N') >= 6 || in_array($day->format('m-d'), self::FIXED_HOLIDAYS, true)) {
            return false;
        }
        $easter = $this->easterSunday((int) $day->format('Y'));
        $date = $day->format('Y-m-d');

        return $date !== $easter->modify('-2 days')->format('Y-m-d') && $date !== $easter->modify('+1 day')->format('Y-m-d');
    }

    public function nextBusinessDay(DateTimeImmutable $day): DateTimeImmutable
    {
        $day = $day->setTime(0, 0);
        while (!$this->isBusinessDay($day)) {
            $day = $day->modify('+1 day');
        }

        return $day;
    }

    public function easterSunday(int $year): DateTimeImmutable
    {
        $golden = $year % 19;
        $century = intdiv($year, 100);
        $yearOfCentury = $year % 100;
        $leapCorrection = intdiv($century, 4);
        $centuryRest = $century % 4;
        $moonCorrection = intdiv($century + 8, 25);
        $moonShift = intdiv($century - $moonCorrection + 1, 3);
        $epact = ((19 * $golden) + $century - $leapCorrection - $moonShift + 15) % 30;
        $quarters = intdiv($yearOfCentury, 4);
        $yearRest = $yearOfCentury % 4;
        $weekday = (32 + (2 * $centuryRest) + (2 * $quarters) - $epact - $yearRest) % 7;
        $correction = intdiv($golden + (11 * $epact) + (22 * $weekday), 451);
        $month = intdiv($epact + $weekday - (7 * $correction) + 114, 31);
        $day = (($epact + $weekday - (7 * $correction) + 114) % 31) + 1;

        return new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $day));
    }
}
