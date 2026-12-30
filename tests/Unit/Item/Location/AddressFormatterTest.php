<?php declare(strict_types=1);

namespace Tests\Unit\Item\Location;

use App\Entity\Location;
use App\Item\Location\AddressFormatter;
use Module\Geo\Contract\CityView;
use Module\Geo\Contract\DirectoryInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Stubs\BuildsAddresses;

final class AddressFormatterTest extends TestCase
{
    use BuildsAddresses;

    /**
     * @param list<string> $expected
     */
    #[DataProvider('provideAddresses')]
    public function testLinesNameTheCityInTheGivenLanguage(string $street, string $postcode, ?int $cityId, string $locale, array $expected): void
    {
        // Arrange
        $location = new Location()
            ->setName('Studio')
            ->setStreet($street)
            ->setPostcode($postcode)
            ->setCityId($cityId);

        // Act
        $lines = $this->addresses()->lines($location, $locale);

        // Assert
        self::assertSame($expected, $lines);
    }

    /**
     * @return iterable<string, array{string, string, int|null, string, list<string>}>
     */
    public static function provideAddresses(): iterable
    {
        yield 'German' => ['Marienplatz 1', '80331', self::MUNICH, 'de', ['Studio', 'Marienplatz 1', '80331 München']];
        yield 'English' => ['Marienplatz 1', '80331', self::MUNICH, 'en', ['Studio', 'Marienplatz 1', '80331 Munich']];
        yield 'without a city' => ['Marienplatz 1', '80331', null, 'en', ['Studio', 'Marienplatz 1', '80331']];
        yield 'a city the directory does not know' => ['Marienplatz 1', '80331', 99, 'en', ['Studio', 'Marienplatz 1', '80331']];
        yield 'without a street' => ['', '80331', self::MUNICH, 'en', ['Studio', '80331 Munich']];
        yield 'without any address' => ['', '', null, 'en', ['Studio']];
    }

    public function testAPrimedListTakesOneLookupUntilTheServiceIsReset(): void
    {
        // Arrange
        $directory = $this->createMock(DirectoryInterface::class);
        $directory
            ->expects($this->exactly(2))
            ->method('findCities')
            ->willReturnCallback(static fn(array $ids): array => [
                7 => new CityView(7, 7, 'berlin', 'DE', 'Berlin', 'Germany', 52.5, 13.4, 'Europe/Berlin', 1),
            ]);
        $formatter = new AddressFormatter($directory);

        // Act
        $formatter->prime([7, null, 8, 7], 'en');
        $known = $formatter->cityName(7, 'en');
        $unknown = $formatter->cityName(8, 'en');
        $formatter->prime([7, 8], 'en');
        $formatter->reset();
        $formatter->cityName(7, 'en');

        // Assert
        self::assertSame('Berlin', $known);
        self::assertSame('', $unknown);
    }
}
