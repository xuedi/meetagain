<?php declare(strict_types=1);

namespace Module\Acknowledgement\Tests\Unit\Internal\Comparison;

use Module\Acknowledgement\Internal\Comparison\Alignment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AlignmentTest extends TestCase
{
    /**
     * @param list<string> $before
     * @param list<string> $after
     * @param list<array{?int, ?int}> $expected
     */
    #[DataProvider('provideLists')]
    public function testPairs(array $before, array $after, array $expected): void
    {
        // Act
        $pairs = new Alignment()->pairs($before, $after);

        // Assert
        self::assertSame($expected, $pairs);
    }

    /**
     * @return iterable<string, array{list<string>, list<string>, list<array{?int, ?int}>}>
     */
    public static function provideLists(): iterable
    {
        yield 'two empty lists have no pairs' => [[], [], []];
        yield 'equal entries meet' => [['a', 'b'], ['a', 'b'], [[0, 0], [1, 1]]];
        yield 'an entry inserted on top leaves the others paired' => [['a', 'b'], ['x', 'a', 'b'], [[null, 0], [0, 1], [1, 2]]];
        yield 'a removed entry stands alone' => [['a', 'b', 'c'], ['a', 'c'], [[0, 0], [1, null], [2, 1]]];
        yield 'a replaced entry is one pair' => [['a', 'b', 'c'], ['a', 'x', 'c'], [[0, 0], [1, 1], [2, 2]]];
        yield 'everything is new' => [[], ['a', 'b'], [[null, 0], [null, 1]]];
        yield 'everything is gone' => [['a'], [], [[0, null]]];
        yield 'a changed tail with one more entry' => [['a', 'b'], ['a', 'x', 'y'], [[0, 0], [1, 1], [null, 2]]];
    }
}
