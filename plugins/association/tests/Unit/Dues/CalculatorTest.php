<?php declare(strict_types=1);

namespace Plugin\Association\Tests\Unit\Dues;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Plugin\Association\Dues\Calculator;
use Plugin\Association\Dues\Period;
use Plugin\Association\Entity\AgeReference;
use Plugin\Association\Entity\BillingPeriod;
use Plugin\Association\Entity\DuesRate;
use Plugin\Association\Entity\DuesSchedule;
use Plugin\Association\Entity\MembershipType;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\ProRata;

class CalculatorTest extends TestCase
{
    private MembershipType $adults;
    private DuesSchedule $schedule;

    protected function setUp(): void
    {
        $organization = new Organization('7', new DateTimeImmutable('2020-01-01'));
        $this->adults = new MembershipType($organization, new DateTimeImmutable('2020-01-01'));
        $this->schedule = new DuesSchedule($organization, new DateTimeImmutable('2026-01-01'), new DateTimeImmutable('2025-12-01'));
        $this->schedule->setPeriod(BillingPeriod::Yearly);
        $this->schedule->setProRata(ProRata::StartedMonth);
        $this->schedule->setAgeReference(AgeReference::JanuaryFirst);
        $this->rate(null, 17, 12000);
        $this->rate(null, null, 18000);
    }

    public function testTheAgeBracketWinsOverTheUnbracketedRate(): void
    {
        // Arrange
        $calculator = new Calculator();
        $period = $calculator->periodStarting(BillingPeriod::Yearly, new DateTimeImmutable('2026-01-01'));

        // Act
        $minor = $calculator->quote($this->schedule, $this->adults, new DateTimeImmutable('2009-01-02'), new DateTimeImmutable('2020-01-01'), null, $period);
        $adult = $calculator->quote($this->schedule, $this->adults, new DateTimeImmutable('2008-01-01'), new DateTimeImmutable('2020-01-01'), null, $period);
        $unknown = $calculator->quote($this->schedule, $this->adults, null, new DateTimeImmutable('2020-01-01'), null, $period);

        // Assert
        static::assertSame([16, 12000], [$minor->age, $minor->amount]);
        static::assertSame([18, 18000], [$adult->age, $adult->amount]);
        static::assertSame([null, 18000], [$unknown->age, $unknown->amount]);
    }

    public function testAMemberJoiningMidYearPaysFromTheMonthTheyJoin(): void
    {
        // Arrange
        $calculator = new Calculator();
        $period = $calculator->periodStarting(BillingPeriod::Yearly, new DateTimeImmutable('2026-01-01'));

        // Act
        $quote = $calculator->quote($this->schedule, $this->adults, null, new DateTimeImmutable('2026-09-15'), null, $period);

        // Assert
        static::assertSame([4, 12, 6000], [$quote->months, $quote->periodMonths, $quote->amount]);
    }

    public function testFullMonthsStartWithTheNextMonth(): void
    {
        // Arrange
        $calculator = new Calculator();
        $this->schedule->setProRata(ProRata::FullMonth);
        $period = $calculator->periodStarting(BillingPeriod::Yearly, new DateTimeImmutable('2026-01-01'));

        // Act
        $quote = $calculator->quote($this->schedule, $this->adults, null, new DateTimeImmutable('2026-09-15'), null, $period);

        // Assert
        static::assertSame([3, 4500], [$quote->months, $quote->amount]);
    }

    public function testAQuarterlyScheduleSplitsTheYear(): void
    {
        // Act
        $periods = new Calculator()->periodsOf(BillingPeriod::Quarterly, 2026);

        // Assert
        static::assertSame(
            ['2026-01-01', '2026-04-01', '2026-07-01', '2026-10-01'],
            array_map(static fn(Period $period): string => $period->start->format('Y-m-d'), $periods),
        );
        static::assertSame('2026-03-31', $periods[0]->end->format('Y-m-d'));
    }

    private function rate(?int $from, ?int $to, int $amount): void
    {
        $rate = new DuesRate($this->schedule, $this->adults);
        $rate->setAgeFrom($from);
        $rate->setAgeTo($to);
        $rate->setAmount($amount);
        $this->schedule->addRate($rate);
    }
}
