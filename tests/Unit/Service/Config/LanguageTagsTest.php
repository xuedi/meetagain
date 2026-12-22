<?php declare(strict_types=1);

namespace Tests\Unit\Service\Config;

use App\Service\Config\LanguageTags;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

class LanguageTagsTest extends TestCase
{
    /** @return array<string, array{string, string, string}> */
    public static function tagProvider(): array
    {
        return [
            'simplified chinese' => ['zh', 'zh-Hans', 'zh_Hans'],
            'traditional chinese' => ['zt', 'zh-Hant', 'zh_Hant'],
            'a code without an entry' => ['de', 'de', 'de'],
        ];
    }

    #[DataProvider('tagProvider')]
    public function testACodeMapsToItsStandardTagAndIcuLocale(string $code, string $tag, string $intl): void
    {
        // Arrange
        $subject = new LanguageTags();

        // Act
        $actual = [$subject->standardTag($code), $subject->intlLocale($code)];

        // Assert
        static::assertSame([$tag, $intl], $actual);
    }

    public function testTraditionalChineseReadsTheTaiwaneseGeoNamesLanguages(): void
    {
        // Arrange
        $subject = new LanguageTags();

        // Act
        $actual = [$subject->geonamesLanguages('zt'), $subject->geonamesLanguages('zh')];

        // Assert
        static::assertSame([['zh-TW', 'zh-Hant'], ['zh']], $actual);
    }

    /** @return array<string, array{string, list<string>, string}> */
    public static function acceptLanguageProvider(): array
    {
        $both = ['en', 'de', 'zh', 'zt'];
        $simplifiedOnly = ['en', 'de', 'zh'];

        return [
            'taiwan' => ['zh-TW,zh;q=0.9,en;q=0.8', $both, 'zt'],
            'hong kong' => ['zh-HK', $both, 'zt'],
            'macau' => ['zh-MO', $both, 'zt'],
            'traditional script' => ['zh-Hant', $both, 'zt'],
            'traditional script with region' => ['zh-Hant-TW', $both, 'zt'],
            'mainland' => ['zh-CN', $both, 'zh'],
            'singapore' => ['zh-SG', $both, 'zh'],
            'bare chinese' => ['zh', $both, 'zh'],
            'simplified script in hong kong' => ['zh-Hans-HK', $both, 'zh'],
            'taiwan without traditional enabled' => ['zh-TW', $simplifiedOnly, 'zh'],
            'quality order wins' => ['fr, de;q=0.9, zh-TW;q=0.5', $both, 'de'],
            'no match falls back to the first code' => ['ja', $both, 'en'],
        ];
    }

    /** @param list<string> $codes */
    #[DataProvider('acceptLanguageProvider')]
    public function testAcceptLanguageResolvesToAnEnabledCode(string $header, array $codes, string $expected): void
    {
        // Arrange
        $subject = new LanguageTags();
        $request = new Request();
        $request->headers->set('Accept-Language', $header);

        // Act
        $actual = $subject->preferredCode($request, $codes);

        // Assert
        static::assertSame($expected, $actual);
    }

    public function testNoEnabledCodeHasNoPreference(): void
    {
        // Arrange
        $subject = new LanguageTags();
        $request = new Request();
        $request->headers->set('Accept-Language', 'zh-TW');

        // Act
        $actual = $subject->preferredCode($request, []);

        // Assert
        static::assertNull($actual);
    }

    public function testOnlyTheChineseVariantsOfferCountryFlags(): void
    {
        // Arrange
        $subject = new LanguageTags();

        // Act
        $actual = [$subject->flagCountries('zh'), $subject->flagCountries('zt'), $subject->flagCountries('de')];

        // Assert
        static::assertSame([['cn', 'sg', 'my'], ['tw', 'hk', 'mo'], []], $actual);
    }
}
