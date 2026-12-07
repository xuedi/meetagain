<?php declare(strict_types=1);

namespace Plugin\Association\Tests\Unit\Sepa;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Plugin\Association\Sepa\Calendar;

class CalendarTest extends TestCase
{
    /** @return iterable<string, array{string, bool}> */
    public static function dayProvider(): iterable
    {
        yield 'an ordinary Monday' => ['2026-03-02', true];
        yield 'a Saturday' => ['2026-03-07', false];
        yield 'New Year' => ['2026-01-01', false];
        yield 'Good Friday' => ['2026-04-03', false];
        yield 'Easter Monday' => ['2026-04-06', false];
        yield 'Labour Day' => ['2026-05-01', false];
        yield 'Christmas Day' => ['2026-12-25', false];
        yield 'St Stephen' => ['2026-12-26', false];
        yield 'German Unity Day is a TARGET2 day' => ['2026-10-05', true];
        yield 'Christmas Eve is a TARGET2 day' => ['2026-12-24', true];
    }

    #[DataProvider('dayProvider')]
    public function testTarget2BusinessDays(string $day, bool $open): void
    {
        // Act
        $result = new Calendar()->isBusinessDay(new DateTimeImmutable($day));

        // Assert
        static::assertSame($open, $result);
    }

    public function testTheNextBusinessDaySkipsEaster(): void
    {
        // Act
        $next = new Calendar()->nextBusinessDay(new DateTimeImmutable('2026-04-03'));

        // Assert
        static::assertSame('2026-04-07', $next->format('Y-m-d'));
    }

    public function testEasterSunday(): void
    {
        // Arrange
        $calendar = new Calendar();

        // Act
        $days = array_map(static fn(int $year): string => $calendar->easterSunday($year)->format('Y-m-d'), [2024, 2026, 2027, 2038]);

        // Assert
        static::assertSame(['2024-03-31', '2026-04-05', '2027-03-28', '2038-04-25'], $days);
    }
}
