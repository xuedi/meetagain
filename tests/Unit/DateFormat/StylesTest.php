<?php declare(strict_types=1);

namespace Tests\Unit\DateFormat;

use App\DateFormat\DateStyle;
use App\DateFormat\Kind;
use App\DateFormat\Styles;
use App\DateFormat\TimeStyle;
use DateTimeImmutable;
use DateTimeZone;
use IntlDateFormatter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class StylesTest extends TestCase
{
    private const string SAMPLE = '2025-12-30 14:30:00';

    #[DataProvider('dateProvider')]
    public function testEveryDateStyleFormatsTheSampleInEveryLocale(DateStyle $style, string $locale, string $expected): void
    {
        // Arrange
        $styles = new Styles($style);

        // Act
        $formatted = $styles->format($this->sample(), Kind::Date, $locale);

        // Assert
        static::assertSame($expected, $formatted);
    }

    public static function dateProvider(): iterable
    {
        $numeric = [
            'iso' => [DateStyle::Iso, '2025-12-30'],
            'dotted' => [DateStyle::Dotted, '30.12.2025'],
            'slash day first' => [DateStyle::SlashDayFirst, '30/12/2025'],
            'slash month first' => [DateStyle::SlashMonthFirst, '12/30/2025'],
        ];
        foreach (['en', 'de', 'fr', 'es', 'zh'] as $locale) {
            foreach ($numeric as $name => [$style, $expected]) {
                yield $name . ' in ' . $locale => [$style, $locale, $expected];
            }
        }

        yield 'long in en' => [DateStyle::Long, 'en', '30. December 2025'];
        yield 'long in de' => [DateStyle::Long, 'de', '30. Dezember 2025'];
        yield 'long in fr' => [DateStyle::Long, 'fr', '30. décembre 2025'];
        yield 'long in es' => [DateStyle::Long, 'es', '30. diciembre 2025'];
        yield 'long in zh' => [DateStyle::Long, 'zh', '30. 十二月 2025'];
        yield 'written in en' => [DateStyle::Written, 'en', 'December 30, 2025'];
        yield 'written in de' => [DateStyle::Written, 'de', '30. Dezember 2025'];
        yield 'written in fr' => [DateStyle::Written, 'fr', '30 décembre 2025'];
        yield 'written in es' => [DateStyle::Written, 'es', '30 de diciembre de 2025'];
        yield 'written in zh' => [DateStyle::Written, 'zh', '2025年12月30日'];
    }

    #[DataProvider('writtenExampleProvider')]
    public function testTheWrittenStyleReadsAsASentence(TimeStyle $time, string $locale, string $expected): void
    {
        // Arrange
        $styles = new Styles(DateStyle::Written, $time);

        // Act
        $formatted = $styles->format($this->sample(), Kind::DateTime, $locale);

        // Assert
        static::assertSame($expected, $formatted);
    }

    public static function writtenExampleProvider(): iterable
    {
        yield 'en 24 hours' => [TimeStyle::H24, 'en', 'December 30, 2025 at 14:30'];
        yield 'en 12 hours' => [TimeStyle::H12, 'en', "December 30, 2025 at 2:30\u{202F}PM"];
        yield 'de 24 hours' => [TimeStyle::H24, 'de', '30. Dezember 2025 um 14:30'];
    }

    #[DataProvider('writtenLocaleProvider')]
    public function testTheWrittenDateTimeKeepsTheWrittenDateAndTheChosenTime(string $locale): void
    {
        // Arrange
        $h24 = new Styles(DateStyle::Written, TimeStyle::H24);
        $h12 = new Styles(DateStyle::Written, TimeStyle::H12);
        $date = $h24->format($this->sample(), Kind::Date, $locale);
        $dayPeriod = new IntlDateFormatter($locale, IntlDateFormatter::NONE, IntlDateFormatter::NONE, 'UTC', null, 'a');
        $afternoon = (string) $dayPeriod->format($this->sample());

        // Act
        $with24 = $h24->format($this->sample(), Kind::DateTime, $locale);
        $with12 = $h12->format($this->sample(), Kind::DateTime, $locale);

        // Assert
        static::assertStringStartsWith($date, $with24);
        static::assertStringEndsWith('14:30', $with24);
        static::assertStringStartsWith($date, $with12);
        static::assertStringContainsString('2:30', $with12);
        static::assertStringContainsString($afternoon, $with12);
        static::assertStringNotContainsString('14:30', $with12);
    }

    public static function writtenLocaleProvider(): iterable
    {
        foreach (['en', 'de', 'fr', 'es', 'zh'] as $locale) {
            yield $locale => [$locale];
        }
    }

    #[DataProvider('timeProvider')]
    public function testEveryTimeStyleFormatsTheSample(TimeStyle $style, string $locale, string $expected): void
    {
        // Arrange
        $styles = new Styles(time: $style);

        // Act
        $formatted = $styles->format($this->sample(), Kind::Time, $locale);

        // Assert
        static::assertSame($expected, $formatted);
    }

    public static function timeProvider(): iterable
    {
        yield '24 hours' => [TimeStyle::H24, 'en', '14:30'];
        yield '12 hours' => [TimeStyle::H12, 'en', '02:30 PM'];
    }

    public function testADateTimeJoinsTheDateAndTheTime(): void
    {
        // Arrange
        $styles = new Styles(DateStyle::SlashMonthFirst, TimeStyle::H12);

        // Act
        $formatted = $styles->format($this->sample(), Kind::DateTime, 'en');

        // Assert
        static::assertSame('12/30/2025 02:30 PM', $formatted);
    }

    public function testTheFormatFollowsTheGivenTimezone(): void
    {
        // Arrange
        $styles = new Styles();

        // Act
        $formatted = $styles->format($this->sample(), Kind::DateTime, 'en', new DateTimeZone('Asia/Shanghai'));

        // Assert
        static::assertSame('2025-12-30 22:30', $formatted);
    }

    #[DataProvider('pickerProvider')]
    public function testThePickerFormatMatchesTheDisplayPattern(DateStyle $date, TimeStyle $time, string $expected): void
    {
        // Arrange
        $styles = new Styles($date, $time);

        // Act
        $picker = $styles->pickerFormat(Kind::DateTime);

        // Assert
        static::assertSame($expected, $picker);
    }

    public static function pickerProvider(): iterable
    {
        yield 'iso 24 hours' => [DateStyle::Iso, TimeStyle::H24, 'Y-m-d H:i'];
        yield 'dotted 24 hours' => [DateStyle::Dotted, TimeStyle::H24, 'd.m.Y H:i'];
        yield 'slash day first 24 hours' => [DateStyle::SlashDayFirst, TimeStyle::H24, 'd/m/Y H:i'];
        yield 'slash month first 12 hours' => [DateStyle::SlashMonthFirst, TimeStyle::H12, 'm/d/Y G:i K'];
        yield 'long 24 hours' => [DateStyle::Long, TimeStyle::H24, 'j. F Y H:i'];
        yield 'written 24 hours' => [DateStyle::Written, TimeStyle::H24, 'F j, Y H:i'];
    }

    public function testTheKeyNamesBothStyles(): void
    {
        // Arrange
        $styles = new Styles(DateStyle::Long, TimeStyle::H12);

        // Act
        $key = $styles->key();

        // Assert
        static::assertSame('long.h12', $key);
    }

    private function sample(): DateTimeImmutable
    {
        return new DateTimeImmutable(self::SAMPLE, new DateTimeZone('UTC'));
    }
}
