<?php declare(strict_types=1);

namespace Plugin\Association\Tests\Unit\Import;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Plugin\Association\Entity\ExitReason;
use Plugin\Association\Import\Parser;
use Symfony\Component\Clock\MockClock;

class ParserTest extends TestCase
{
    public static function dateProvider(): iterable
    {
        yield 'German date' => ['01.04.2019', '2019-04-01'];
        yield 'German date without leading zeros' => ['1.4.2019', '2019-04-01'];
        yield 'two-digit year up to this year is this century' => ['01.04.26', '2026-04-01'];
        yield 'two-digit year after this year is the last century' => ['01.04.27', '1927-04-01'];
        yield 'ISO date' => ['2019-04-01', '2019-04-01'];
        yield 'a time after the date is ignored' => ['01.04.2019 00:00:00', '2019-04-01'];
        yield 'ISO date with time' => ['2019-04-01T10:00:00', '2019-04-01'];
        yield 'a day that does not exist' => ['31.02.2019', null];
        yield 'month and day swapped American style' => ['04/01/2019', null];
        yield 'text' => ['seit 1990', null];
        yield 'empty' => ['', null];
    }

    #[DataProvider('dateProvider')]
    public function testADateIsReadOrRefusedNeverGuessed(string $cell, ?string $expected): void
    {
        // Act
        $date = $this->parser()->date($cell);

        // Assert
        static::assertSame($expected, $date?->format('Y-m-d'));
    }

    public function testADateCellLosesItsTime(): void
    {
        // Act
        $date = $this->parser()->date(new DateTimeImmutable('2019-04-01 13:45'));

        // Assert
        static::assertSame('2019-04-01 00:00', $date?->format('Y-m-d H:i'));
    }

    public static function consentProvider(): iterable
    {
        yield 'a date keeps the date' => ['15.03.2023', '2023-03-15'];
        yield 'ja is a bare yes' => ['Ja', true];
        yield 'x is a bare yes' => ['x', true];
        yield 'a tick is a bare yes' => ['✓', true];
        yield 'nein records nothing' => ['nein', null];
        yield 'empty records nothing' => ['', null];
        yield 'an unknown value records nothing' => ['vielleicht', null];
    }

    #[DataProvider('consentProvider')]
    public function testAConsentIsADateABareYesOrNothing(string $cell, string|bool|null $expected): void
    {
        // Act
        $consent = $this->parser()->consent($cell);

        // Assert
        static::assertSame($expected, $consent instanceof DateTimeImmutable ? $consent->format('Y-m-d') : $consent);
    }

    public static function exitReasonProvider(): iterable
    {
        yield 'verstorben' => ['verstorben', ExitReason::Deceased];
        yield 'Tod' => ['Tod', ExitReason::Deceased];
        yield 'Ausschluss' => ['Ausschluss aus dem Verein', ExitReason::Expelled];
        yield 'expelled' => ['Expelled', ExitReason::Expelled];
        yield 'Kündigung' => ['Kündigung durch Mitglied', ExitReason::Notice];
        yield 'unknown text' => ['Umzug', ExitReason::Other];
        yield 'empty' => ['', null];
    }

    #[DataProvider('exitReasonProvider')]
    public function testAnExitReasonIsReadFromGermanOrEnglishWords(string $cell, ?ExitReason $expected): void
    {
        // Act & Assert
        static::assertSame($expected, $this->parser()->exitReason($cell));
    }

    public static function streetProvider(): iterable
    {
        yield 'joined' => ['Hofweg', '108', 'Hofweg 108'];
        yield 'no house number' => ['Hofweg 108', '', 'Hofweg 108'];
        yield 'already in the street' => ['Hofweg 108', '108', 'Hofweg 108'];
    }

    #[DataProvider('streetProvider')]
    public function testAHouseNumberIsJoinedToTheStreet(string $street, string $houseNumber, string $expected): void
    {
        // Act & Assert
        static::assertSame($expected, $this->parser()->street($street, $houseNumber));
    }

    public static function fullNameProvider(): iterable
    {
        yield 'last, first' => ['Muster, Erika', ['Erika', 'Muster']];
        yield 'first last' => ['Erika Muster', ['Erika', 'Muster']];
        yield 'several first names' => ['Erika  Maria Muster', ['Erika Maria', 'Muster']];
        yield 'one word is the last name' => ['Muster', ['', 'Muster']];
    }

    /**
     * @param array{string, string} $expected
     */
    #[DataProvider('fullNameProvider')]
    public function testAFullNameIsSplit(string $name, array $expected): void
    {
        // Act & Assert
        static::assertSame($expected, $this->parser()->fullName($name));
    }

    private function parser(): Parser
    {
        return new Parser(new MockClock('2026-11-30'));
    }
}
