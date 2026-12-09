<?php declare(strict_types=1);

namespace Plugin\Association\Tests\Unit\Sepa;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Plugin\Association\Jurisdiction\NoticeCalendar;
use Plugin\Association\Sepa\Scheme;

class SchemeTest extends TestCase
{
    /** @return iterable<string, array{string, bool}> */
    public static function creditorIdProvider(): iterable
    {
        yield 'the Bundesbank test identifier' => ['DE98ZZZ09999999999', true];
        yield 'the business code does not count' => ['DE98ABC09999999999', true];
        yield 'lowercase and spaces are read' => ['de98 zzz 0999 9999 999', true];
        yield 'a wrong check number' => ['DE97ZZZ09999999999', false];
        yield 'too short' => ['DE98ZZZ', false];
    }

    #[DataProvider('creditorIdProvider')]
    public function testTheCreditorIdentifierIsCheckedWithoutItsBusinessCode(string $creditorId, bool $valid): void
    {
        // Act
        $result = $this->scheme()->isCreditorId($creditorId);

        // Assert
        static::assertSame($valid, $result);
    }

    public function testAMandateLapsesThirtySixMonthsAfterItsLastUse(): void
    {
        // Act
        $lapses = $this->scheme()->lapsesAfter(new DateTimeImmutable('2023-03-31 14:00'));

        // Assert
        static::assertSame('2026-03-31', $lapses->format('Y-m-d'));
    }

    public function testAMandateStaysOnRecordAfterItsLastUse(): void
    {
        // Act
        $until = $this->scheme()->retainedUntil(new DateTimeImmutable('2026-03-02'));

        // Assert
        static::assertSame('2027-05-02', $until->format('Y-m-d'));
    }

    public function testOnlyClosedAccountAndRevokedMandateCodesMakeAMandateUnusable(): void
    {
        // Arrange
        $scheme = $this->scheme();

        // Act
        $codes = array_filter(['AC01', 'AC04', 'AC06', 'AM04', 'MD01', 'MD06', 'MD07', 'MS03'], $scheme->makesUnusable(...));

        // Assert
        static::assertSame(['AC01', 'AC04', 'MD01', 'MD07'], array_values($codes));
    }

    public function testAReferenceKeepsToTheSepaCharacterSetAndLength(): void
    {
        // Arrange
        $scheme = $this->scheme();

        // Act
        $results = [
            $scheme->isReference('JCM-12-M1'),
            $scheme->isReference('JCM 12'),
            $scheme->isReference('Müller-1'),
            $scheme->isReference(str_repeat('A', 36)),
        ];

        // Assert
        static::assertSame([true, false, false, false], $results);
    }

    public function testTheEeaHoldsSwitzerlandAndBritainOutside(): void
    {
        // Arrange
        $scheme = $this->scheme();

        // Act
        $results = [$scheme->isEea('DE'), $scheme->isEea('NO'), $scheme->isEea('CH'), $scheme->isEea('GB')];

        // Assert
        static::assertSame([true, true, false, false], $results);
    }

    private function scheme(): Scheme
    {
        return new Scheme(new NoticeCalendar());
    }
}
