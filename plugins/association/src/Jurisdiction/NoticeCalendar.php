<?php declare(strict_types=1);

namespace Plugin\Association\Jurisdiction;

use DateTimeImmutable;

final readonly class NoticeCalendar
{
    public function exitDate(DateTimeImmutable $noticeReceivedOn, Parameters $parameters): DateTimeImmutable
    {
        $received = $noticeReceivedOn->setTime(0, 0);
        $periodEnd = $parameters->noticeMonths > 0 ? $this->addMonths($received, $parameters->noticeMonths) : $received;

        return $parameters->endOfBusinessYearOnly ? $this->businessYearEnd($periodEnd, $parameters) : $periodEnd;
    }

    private function addMonths(DateTimeImmutable $date, int $months): DateTimeImmutable
    {
        $index = ((int) $date->format('Y') * 12) + (int) $date->format('n') - 1 + $months;
        $year = intdiv($index, 12);
        $month = ($index % 12) + 1;
        $first = $date->setDate($year, $month, 1);

        return $first->setDate($year, $month, min((int) $date->format('j'), (int) $first->format('t')));
    }

    private function businessYearEnd(DateTimeImmutable $date, Parameters $parameters): DateTimeImmutable
    {
        $year = (int) $date->format('Y');
        $start = $date->setDate($year, $parameters->businessYearStartMonth, $parameters->businessYearStartDay);
        if ($start > $date) {
            $start = $start->setDate($year - 1, $parameters->businessYearStartMonth, $parameters->businessYearStartDay);
        }

        return $start->modify('+1 year')->modify('-1 day');
    }
}
