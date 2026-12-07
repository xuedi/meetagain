<?php declare(strict_types=1);

namespace Plugin\Association\Dues;

use DateTimeImmutable;
use Plugin\Association\Entity\AgeReference;
use Plugin\Association\Entity\BillingPeriod;
use Plugin\Association\Entity\DuesRate;
use Plugin\Association\Entity\DuesSchedule;
use Plugin\Association\Entity\MembershipType;
use Plugin\Association\Entity\ProRata;

final readonly class Calculator
{
    private const string OPEN_END = '9999-12-31';

    public function quote(
        DuesSchedule $schedule,
        ?MembershipType $type,
        ?DateTimeImmutable $birthDate,
        DateTimeImmutable $joinedOn,
        ?DateTimeImmutable $exitOn,
        Period $period,
    ): Quote {
        $periodMonths = $schedule->getPeriod()->months();
        $age = $birthDate === null ? null : $birthDate->diff($this->referenceDay($schedule, $period))->y;
        $rate = $type === null ? null : $this->rateOf($schedule, $type, $age);
        $months = $this->months($schedule->getProRata(), $joinedOn, $exitOn, $period, $periodMonths);
        $amount = 0;
        if ($rate !== null) {
            $amount = $months === $periodMonths ? $rate->getAmount() : intdiv(($rate->getAmount() * $months * 2) + $periodMonths, $periodMonths * 2);
        }

        return new Quote($rate, $age, $months, $periodMonths, $amount);
    }

    public function periodStarting(BillingPeriod $billing, DateTimeImmutable $start): Period
    {
        $start = $start->setTime(0, 0);
        $end = $start->modify(sprintf('+%d months', $billing->months()))->modify('-1 day');

        return new Period($start, $end);
    }

    /**
     * @return list<Period>
     */
    public function periodsOf(BillingPeriod $billing, int $year): array
    {
        $periods = [];
        for ($month = 1; $month <= 12; $month += $billing->months()) {
            $periods[] = $this->periodStarting($billing, new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month)));
        }

        return $periods;
    }

    public function isActiveIn(DateTimeImmutable $joinedOn, ?DateTimeImmutable $exitOn, Period $period): bool
    {
        $exit = $exitOn?->format('Y-m-d') ?? self::OPEN_END;

        return $joinedOn->format('Y-m-d') <= $period->end->format('Y-m-d') && $exit >= $period->start->format('Y-m-d');
    }

    private function referenceDay(DuesSchedule $schedule, Period $period): DateTimeImmutable
    {
        if ($schedule->getAgeReference() !== AgeReference::JanuaryFirst) {
            return $period->start;
        }
        $year = $period->start->format('Y');

        return new DateTimeImmutable($year . '-01-01');
    }

    private function rateOf(DuesSchedule $schedule, MembershipType $type, ?int $age): ?DuesRate
    {
        $fallback = null;
        foreach ($schedule->getRates() as $rate) {
            if ($rate->getMembershipType() !== $type) {
                continue;
            }
            if (!$rate->isAgeBracketed()) {
                $fallback ??= $rate;
                continue;
            }
            if ($rate->covers($age)) {
                return $rate;
            }
        }

        return $fallback;
    }

    private function months(ProRata $proRata, DateTimeImmutable $joinedOn, ?DateTimeImmutable $exitOn, Period $period, int $periodMonths): int
    {
        if (!$this->isActiveIn($joinedOn, $exitOn, $period)) {
            return 0;
        }
        if ($proRata === ProRata::None) {
            return $periodMonths;
        }

        $from = max($joinedOn->format('Y-m-d'), $period->start->format('Y-m-d'));
        $to = min($exitOn?->format('Y-m-d') ?? self::OPEN_END, $period->end->format('Y-m-d'));
        $months = 0;
        $monthStart = $period->start;
        for ($index = 0; $index < $periodMonths; ++$index) {
            $first = $monthStart->format('Y-m-d');
            $last = $monthStart->modify('last day of this month')->format('Y-m-d');
            $touched = $first <= $to && $last >= $from;
            $covered = $from <= $first && $to >= $last;
            if ($proRata === ProRata::StartedMonth && $touched || $proRata === ProRata::FullMonth && $covered) {
                ++$months;
            }
            $monthStart = $monthStart->modify('first day of next month');
        }

        return $months;
    }
}
