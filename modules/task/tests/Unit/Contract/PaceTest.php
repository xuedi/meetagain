<?php declare(strict_types=1);

namespace Module\Task\Tests\Unit\Contract;

use DateTimeImmutable;
use Module\Task\Contract\Pace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PaceTest extends TestCase
{
    /** @return iterable<string, array{list<string>, string, ?string}> */
    public static function provideSteps(): iterable
    {
        yield 'before the first step' => [['12:00:00'], '12:00:00', '12:02:00'];
        yield 'between two steps' => [['12:00:00'], '12:03:00', '12:10:00'];
        yield 'a step that is reached counts as handled' => [['12:00:00'], '12:02:00', '12:10:00'];
        yield 'after the last step' => [['12:00:00'], '12:10:00', null];
        yield 'the earliest of several waits' => [['11:55:00', '12:02:00'], '12:03:00', '12:04:00'];
        yield 'a wait that ended does not hide another' => [['09:00:00', '12:00:00'], '12:03:00', '12:10:00'];
        yield 'nothing waits' => [[], '12:00:00', null];
    }

    /** @param list<string> $starts */
    #[DataProvider('provideSteps')]
    public function testTheNextStepIsTheEarliestOneStillAhead(array $starts, string $after, ?string $expected): void
    {
        // Arrange
        $pace = new Pace([2, 10]);
        $times = array_map(self::at(...), $starts);

        // Act
        $next = $pace->next($times, self::at($after));

        // Assert
        self::assertEquals($expected === null ? null : self::at($expected), $next);
    }

    private static function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-23 ' . $time);
    }
}
