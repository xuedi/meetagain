<?php declare(strict_types=1);

namespace App\Service\Config;

use Symfony\Component\HttpFoundation\Request;

final readonly class LanguageTags
{
    private const array STANDARD_TAGS = ['zh' => 'zh-Hans', 'zt' => 'zh-Hant'];
    private const array GEONAMES_LANGUAGES = ['zt' => ['zh-TW', 'zh-Hant']];
    private const string TRADITIONAL_CODE = 'zt';
    private const array TRADITIONAL_SUBTAGS = ['hant', 'tw', 'hk', 'mo'];
    private const array FLAG_COUNTRIES = ['zh' => ['cn', 'sg', 'my'], 'zt' => ['tw', 'hk', 'mo']];

    public function standardTag(string $code): string
    {
        return self::STANDARD_TAGS[$code] ?? $code;
    }

    public function intlLocale(string $code): string
    {
        return str_replace('-', '_', $this->standardTag($code));
    }

    /**
     * @return list<string>
     */
    public function geonamesLanguages(string $code): array
    {
        return self::GEONAMES_LANGUAGES[$code] ?? [$code];
    }

    /**
     * @return list<string>
     */
    public function flagCountries(string $code): array
    {
        return self::FLAG_COUNTRIES[$code] ?? [];
    }

    /**
     * @param list<string> $codes
     */
    public function preferredCode(Request $request, array $codes): ?string
    {
        if ($codes === []) {
            return null;
        }

        $traditionalEnabled = in_array(self::TRADITIONAL_CODE, $codes, true);
        foreach ($request->getLanguages() as $language) {
            $code = $this->codeOfLanguage($language, $traditionalEnabled);
            if (in_array($code, $codes, true)) {
                return $code;
            }
        }

        return $request->getPreferredLanguage($codes);
    }

    private function codeOfLanguage(string $language, bool $traditionalEnabled): string
    {
        $subtags = explode('_', strtolower($language));
        $primary = $subtags[0];
        if ($primary !== 'zh' || !$traditionalEnabled) {
            return $primary;
        }

        $rest = array_slice($subtags, 1);
        $traditional = !in_array('hans', $rest, true) && array_intersect($rest, self::TRADITIONAL_SUBTAGS) !== [];

        return $traditional ? self::TRADITIONAL_CODE : $primary;
    }
}
