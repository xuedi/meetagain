<?php declare(strict_types=1);

namespace Plugin\Association\Tests\Unit\Finance;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Plugin\Association\Finance\AmountInWords;

class AmountInWordsTest extends TestCase
{
    /** @return iterable<string, array{int, string}> */
    public static function amountProvider(): iterable
    {
        yield 'one euro' => [100, 'ein Euro'];
        yield 'a round amount' => [36000, 'dreihundertsechzig Euro'];
        yield 'with cents' => [12345, 'einhundertdreiundzwanzig Euro fünfundvierzig Cent'];
        yield 'twenty-one' => [2100, 'einundzwanzig Euro'];
        yield 'only cents' => [5, 'fünf Cent'];
    }

    #[DataProvider('amountProvider')]
    public function testTheAmountIsSpelledInGerman(int $minorUnits, string $words): void
    {
        // Act
        $result = new AmountInWords()->german($minorUnits);

        // Assert
        static::assertSame($words, $result);
    }
}
