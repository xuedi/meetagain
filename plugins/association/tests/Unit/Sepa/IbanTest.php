<?php declare(strict_types=1);

namespace Plugin\Association\Tests\Unit\Sepa;

use PHPUnit\Framework\TestCase;
use Plugin\Association\Sepa\Iban;

class IbanTest extends TestCase
{
    public function testAnIbanIsNormalisedFormattedAndMasked(): void
    {
        // Arrange
        $iban = new Iban();

        // Act
        $normalised = $iban->normalise(' de89 3704-0044 0532 0130 00 ');
        $formatted = $iban->format($normalised);
        $masked = $iban->mask($normalised);

        // Assert
        static::assertSame('DE89370400440532013000', $normalised);
        static::assertSame('DE89 3704 0044 0532 0130 00', $formatted);
        static::assertSame('DE89 **** **** **** **30 00', $masked);
        static::assertSame('DE', $iban->country($normalised));
    }

    public function testTheCheckDigitsDecideValidity(): void
    {
        // Arrange
        $iban = new Iban();

        // Act
        $results = [
            $iban->isValid('DE89370400440532013000'),
            $iban->isValid('DE88370400440532013000'),
            $iban->isValid('GB82WEST12345698765432'),
            $iban->isValid('DE89'),
        ];

        // Assert
        static::assertSame([true, false, true, false], $results);
    }

    public function testAFakeIbanKeepsCountryAndLengthAndIsValid(): void
    {
        // Arrange
        $iban = new Iban();

        // Act
        $fake = $iban->fake('NL91ABNA0417164300');

        // Assert
        static::assertStringStartsWith('NL', $fake);
        static::assertSame(18, strlen($fake));
        static::assertSame('ABNA', substr($fake, 4, 4));
        static::assertTrue($iban->isValid($fake));
    }

    public function testTwoSpellingsOfOneIbanAreTheSame(): void
    {
        // Act
        $same = new Iban()->same('DE89 3704 0044 0532 0130 00', 'de89370400440532013000');

        // Assert
        static::assertTrue($same);
    }
}
