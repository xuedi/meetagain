<?php declare(strict_types=1);

namespace Tests\Unit\DataHotfix\Hotfixes;

use App\DataHotfix\Hotfixes\MoveDateFormatToSettings;
use App\DateFormat\Config;
use App\DateFormat\DateStyle;
use App\DateFormat\Preference;
use App\DateFormat\TimeStyle;
use App\Entity\Config as ConfigRow;
use App\Repository\ConfigRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MoveDateFormatToSettingsTest extends TestCase
{
    #[DataProvider('mappingProvider')]
    public function testEveryOfferedLegacyFormatMapsOntoItsStyles(string $legacy, DateStyle $date, TimeStyle $time): void
    {
        // Arrange
        $hotfix = new MoveDateFormatToSettings($this->createStub(ConfigRepository::class), $this->createStub(Preference::class));

        // Act
        $record = $hotfix->map($legacy);

        // Assert
        static::assertEquals(new Config($date, $time), $record);
    }

    public static function mappingProvider(): iterable
    {
        yield 'ISO' => ['Y-m-d H:i', DateStyle::Iso, TimeStyle::H24];
        yield 'EU' => ['d.m.Y H:i', DateStyle::Dotted, TimeStyle::H24];
        yield 'UK' => ['d/m/Y H:i', DateStyle::SlashDayFirst, TimeStyle::H24];
        yield 'US' => ['m/d/Y h:i A', DateStyle::SlashMonthFirst, TimeStyle::H12];
    }

    public function testTheStoredLegacyValueBecomesTheGlobalRecord(): void
    {
        // Arrange
        $configs = $this->createStub(ConfigRepository::class);
        $configs->method('findOneBy')->willReturn(new ConfigRow()->setValue('d.m.Y H:i'));
        $preference = $this->createMock(Preference::class);
        $preference->method('record')->willReturn(null);
        $preference->expects($this->once())->method('save')->with(new Config(DateStyle::Dotted, TimeStyle::H24), null);

        // Act
        new MoveDateFormatToSettings($configs, $preference)->execute();
    }

    public function testAnExistingGlobalRecordIsLeftAlone(): void
    {
        // Arrange
        $configs = $this->createStub(ConfigRepository::class);
        $configs->method('findOneBy')->willReturn(new ConfigRow()->setValue('d.m.Y H:i'));
        $preference = $this->createMock(Preference::class);
        $preference->method('record')->willReturn(new Config(DateStyle::Long, TimeStyle::H12));
        $preference->expects($this->never())->method('save');

        // Act
        new MoveDateFormatToSettings($configs, $preference)->execute();
    }

    public function testAnUnknownLegacyValueStoresNothing(): void
    {
        // Arrange
        $configs = $this->createStub(ConfigRepository::class);
        $configs->method('findOneBy')->willReturn(null);
        $preference = $this->createMock(Preference::class);
        $preference->method('record')->willReturn(null);
        $preference->expects($this->never())->method('save');

        // Act
        new MoveDateFormatToSettings($configs, $preference)->execute();
    }
}
