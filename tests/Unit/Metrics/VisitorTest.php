<?php declare(strict_types=1);

namespace Tests\Unit\Metrics;

use App\Metrics\Visitor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class VisitorTest extends TestCase
{
    /** @return iterable<string, array{string, Visitor}> */
    public static function userAgents(): iterable
    {
        yield 'desktop browser' => ['Mozilla/5.0 (X11; Linux x86_64; rv:145.0) Gecko/20100101 Firefox/145.0', Visitor::Browser];
        yield 'phone whose brand ends in bot' => [
            'Mozilla/5.0 (Linux; Android 13; CUBOT X70) AppleWebKit/537.36 Chrome/140.0 Mobile Safari/537.36',
            Visitor::Browser,
        ];
        yield 'browser of a search company' => ['Mozilla/5.0 (Windows NT 10.0) AppleWebKit/537.36 Chrome/140.0 YaBrowser/25.8 Safari/537.36', Visitor::Browser];
        yield 'search engine' => ['Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)', Visitor::Search];
        yield 'search engine named by its address' => ['Mozilla/5.0 (compatible; YandexBot/3.0; +http://yandex.com/bots)', Visitor::Search];
        yield 'ai crawler' => ['Mozilla/5.0 AppleWebKit/537.36 (compatible; GPTBot/1.2; +https://openai.com/gptbot)', Visitor::Ai];
        yield 'ai fetch for a user' => ['Mozilla/5.0 AppleWebKit/537.36 (compatible; ChatGPT-User/1.0; +https://openai.com/bot)', Visitor::Ai];
        yield 'ai crawler named by its contact address' => ['Mozilla/5.0 (compatible; Crawler/1.0; +crawler@anthropic.com)', Visitor::Ai];
        yield 'other crawler' => ['Mozilla/5.0 (compatible; AhrefsBot/7.0; +http://ahrefs.com/robot/)', Visitor::Bot];
        yield 'command line' => ['curl/8.17.0', Visitor::Bot];
        yield 'nothing sent' => ['', Visitor::Bot];
    }

    #[DataProvider('userAgents')]
    public function testAUserAgentFallsIntoOneClass(string $userAgent, Visitor $expected): void
    {
        // Act
        $visitor = Visitor::fromUserAgent($userAgent);

        // Assert
        static::assertSame($expected, $visitor);
    }
}
