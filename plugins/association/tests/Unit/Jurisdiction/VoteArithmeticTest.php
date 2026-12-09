<?php declare(strict_types=1);

namespace Plugin\Association\Tests\Unit\Jurisdiction;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Plugin\Association\Jurisdiction\VoteArithmetic;

class VoteArithmeticTest extends TestCase
{
    /** @return iterable<string, array{int, int, int, int}> */
    public static function thresholdProvider(): iterable
    {
        yield 'a tenth of 95 rounds up to 10' => [95, 1, 10, 10];
        yield 'a third of 100 is 34, not 33' => [100, 1, 3, 34];
        yield 'half of 7 is 4' => [7, 1, 2, 4];
        yield 'a tenth of 100 is exactly 10' => [100, 1, 10, 10];
        yield 'an empty association still needs one supporter' => [0, 1, 10, 1];
    }

    #[DataProvider('thresholdProvider')]
    public function testTheThresholdIsTheSmallestWholeNumberReachingTheShare(int $members, int $numerator, int $denominator, int $expected): void
    {
        // Arrange
        $arithmetic = new VoteArithmetic();

        // Act
        $threshold = $arithmetic->minorityThreshold($members, $numerator, $denominator);

        // Assert
        static::assertSame($expected, $threshold);
    }
}
