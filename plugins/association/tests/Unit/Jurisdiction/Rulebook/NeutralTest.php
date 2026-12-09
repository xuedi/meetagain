<?php declare(strict_types=1);

namespace Plugin\Association\Tests\Unit\Jurisdiction\Rulebook;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Plugin\Association\Jurisdiction\Majority;
use Plugin\Association\Jurisdiction\NoticeCalendar;
use Plugin\Association\Jurisdiction\Rulebook\Neutral;
use Plugin\Association\Jurisdiction\Tally;
use Plugin\Association\Jurisdiction\VoteArithmetic;

class NeutralTest extends TestCase
{
    /** @return iterable<string, array{string, int, string}> */
    public static function motionProvider(): iterable
    {
        yield 'plain days before the meeting' => ['2026-04-30 19:00', 7, '2026-04-23'];
        yield 'no days ends on the meeting day' => ['2026-04-30 19:00', 0, '2026-04-30'];
    }

    #[DataProvider('motionProvider')]
    public function testTheLastMotionDaySubtractsPlainDays(string $meeting, int $days, string $expected): void
    {
        // Arrange
        $rulebook = new Neutral(new NoticeCalendar(), new VoteArithmetic());

        // Act
        $lastDay = $rulebook->lastMotionDay(new DateTimeImmutable($meeting), $days);

        // Assert
        static::assertSame($expected, $lastDay->format('Y-m-d'));
    }

    public function testAbstentionsAreNotCounted(): void
    {
        // Arrange
        $rulebook = new Neutral(new NoticeCalendar(), new VoteArithmetic());

        // Act
        $carried = $rulebook->carried(Majority::ThreeQuarters, new Tally(3, 1, 20, 24, 30));

        // Assert
        static::assertTrue($carried);
    }
}
