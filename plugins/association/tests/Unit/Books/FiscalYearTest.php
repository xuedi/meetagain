<?php declare(strict_types=1);

namespace Plugin\Association\Tests\Unit\Books;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Plugin\Association\Books\FiscalYear;

class FiscalYearTest extends TestCase
{
    /** @return iterable<string, array{string, int, int, string, string, string}> */
    public static function yearProvider(): iterable
    {
        yield 'calendar year' => ['2026-05-14', 1, 1, '2026-01-01', '2026-12-31', '2026'];
        yield 'the last day of a calendar year' => ['2026-12-31', 1, 1, '2026-01-01', '2026-12-31', '2026'];
        yield 'a July year, after its start' => ['2026-09-30', 7, 1, '2026-07-01', '2027-06-30', '2026/27'];
        yield 'a July year, before its start' => ['2026-02-10', 7, 1, '2025-07-01', '2026-06-30', '2025/26'];
    }

    #[DataProvider('yearProvider')]
    public function testADayBelongsToTheYearThatStartedLast(string $day, int $month, int $startDay, string $start, string $end, string $label): void
    {
        // Act
        $year = FiscalYear::containing(new DateTimeImmutable($day . ' 15:30'), $month, $startDay);

        // Assert
        static::assertSame([$start, $end, $label], [$year->start->format('Y-m-d'), $year->end->format('Y-m-d'), $year->label()]);
    }

    public function testThePreviousYearEndsTheDayBefore(): void
    {
        // Arrange
        $year = FiscalYear::containing(new DateTimeImmutable('2026-03-01'), 7, 1);

        // Act
        $previous = $year->previous();

        // Assert
        static::assertSame(['2024-07-01', '2025-06-30'], [$previous->start->format('Y-m-d'), $previous->end->format('Y-m-d')]);
        static::assertFalse($previous->contains(new DateTimeImmutable('2025-07-01')));
        static::assertTrue($previous->contains(new DateTimeImmutable('2025-06-30 23:00')));
    }
}
