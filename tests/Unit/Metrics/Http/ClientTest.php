<?php declare(strict_types=1);

namespace Tests\Unit\Metrics\Http;

use App\Metrics\Http\Client;
use App\Metrics\Http\Stats;
use App\Metrics\Recorder;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class ClientTest extends TestCase
{
    private const string DSN = 'udp://127.0.0.1:9?app=test';

    public function testTheTimeOfAReadResponseIsCountedOnce(): void
    {
        // Arrange
        $stats = new Stats();
        $client = new Client(new MockHttpClient(new MockResponse(['first', 'second'], ['total_time' => 0.25])), new Recorder(self::DSN, 'test'), $stats);

        // Act
        $content = $client->request('GET', 'https://service.example/')->getContent();

        // Assert
        static::assertSame('firstsecond', $content);
        static::assertSame(250.0, $stats->getMilliseconds());
    }

    public function testReadingOnlyTheStatusCountsToo(): void
    {
        // Arrange
        $stats = new Stats();
        $client = new Client(new MockHttpClient(new MockResponse('', ['total_time' => 0.1])), new Recorder(self::DSN, 'test'), $stats);

        // Act
        $status = $client->request('GET', 'https://service.example/')->getStatusCode();

        // Assert
        static::assertSame(200, $status);
        static::assertSame(100.0, $stats->getMilliseconds());
    }

    public function testTwoCallsAddUp(): void
    {
        // Arrange
        $stats = new Stats();
        $responses = [new MockResponse('a', ['total_time' => 0.1]), new MockResponse('b', ['total_time' => 0.2])];
        $client = new Client(new MockHttpClient($responses), new Recorder(self::DSN, 'test'), $stats);

        // Act
        $client->request('GET', 'https://service.example/a')->getContent();
        $client->request('GET', 'https://service.example/b')->getContent();

        // Assert
        static::assertSame(300.0, $stats->getMilliseconds());
    }

    public function testAFailingCallStillThrows(): void
    {
        // Arrange
        $client = new Client(new MockHttpClient(new MockResponse('', ['error' => 'host unreachable'])), new Recorder(self::DSN, 'test'), new Stats());

        // Assert
        $this->expectException(TransportException::class);

        // Act
        $client->request('GET', 'https://service.example/')->getContent();
    }

    public function testWithoutMetricsTheInnerResponseIsReturnedUntouched(): void
    {
        // Arrange
        $stats = new Stats();
        $client = new Client(new MockHttpClient(new MockResponse('body', ['total_time' => 0.25])), new Recorder(null, 'test'), $stats);

        // Act
        $response = $client->request('GET', 'https://service.example/');
        $content = '';
        foreach ($client->stream($response) as $chunk) {
            $content .= $chunk->getContent();
        }

        // Assert
        static::assertInstanceOf(MockResponse::class, $response);
        static::assertSame('body', $content);
        static::assertSame(0.0, $stats->getMilliseconds());
    }
}
