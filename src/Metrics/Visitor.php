<?php declare(strict_types=1);

namespace App\Metrics;

enum Visitor: string
{
    private const string AI_PATTERN = '/openai|anthropic|perplexity|mistral|meta-external|amazonbot|ccbot|bytespider/i';
    private const string SEARCH_PATTERN = '#googlebot|google-inspectiontool|googleother|bingbot|bingpreview|duckduckbot|yandex\.com/bots|baiduspider|applebot|seznambot|qwantbot|qwantify#i';
    private const string BOT_PATTERN = '#(?<!cu)bot|crawl|spider|slurp|curl|wget|python|go-http|java/|okhttp|libwww|httpclient|axios|node-fetch|php/|ruby|headless|monitor|gatus|kube-probe|facebookexternalhit#i';

    case Browser = 'browser';
    case Search = 'search';
    case Ai = 'ai';
    case Bot = 'bot';

    public static function fromUserAgent(string $userAgent): self
    {
        return match (true) {
            preg_match(self::AI_PATTERN, $userAgent) === 1 => self::Ai,
            preg_match(self::SEARCH_PATTERN, $userAgent) === 1 => self::Search,
            trim($userAgent) === '' || preg_match(self::BOT_PATTERN, $userAgent) === 1 => self::Bot,
            default => self::Browser,
        };
    }
}
