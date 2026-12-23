<?php declare(strict_types=1);

namespace Tests\Unit\Metrics;

use App\Metrics\Dbal\Stats;
use App\Metrics\Http\Stats as ExternalStats;
use App\Metrics\Point;
use App\Metrics\Recorder;
use App\Metrics\TerminateSubscriber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Tests\Module\UdpListener;

class TerminateSubscriberTest extends TestCase
{
    public function testRequestIsSentWithRouteStatusClassAndQueryCount(): void
    {
        // Arrange
        $listener = new UdpListener();
        $stats = new Stats();
        $stats->record((int) hrtime(true));
        $stats->record((int) hrtime(true));
        $externalStats = new ExternalStats();
        $externalStats->record(120.5);
        $subscriber = new TerminateSubscriber(new Recorder($listener->dsn(), 'prod'), $stats, $externalStats);
        $request = Request::create('https://example.org/en/events?secret=1', 'GET', server: [
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (X11; Linux x86_64; rv:145.0) Gecko/20100101 Firefox/145.0',
        ]);
        $request->attributes->set('_route', 'app_event');
        $event = new TerminateEvent($this->createStub(HttpKernelInterface::class), $request, new Response('', 404));

        // Act
        $subscriber->onKernelTerminate($event);

        // Assert
        $line = explode("\n", $listener->receive()[0])[0];
        static::assertStringStartsWith(
            'http_request,app=test,env=prod,route=app_event,method=GET,status=4xx,host=example.org,area=public,locale=none,visitor=browser ',
            $line,
        );
        static::assertStringContainsString('db_queries=2i', $line);
        static::assertStringContainsString('external_ms=120.5', $line);
        static::assertStringNotContainsString('secret', $line);
    }

    public function testWhatAWorkerRecordsIsSentWhenItsMessageIsDoneBeforeTheResetEmptiesTheBuffer(): void
    {
        // Arrange
        $listener = new UdpListener();
        $recorder = new Recorder($listener->dsn(), 'prod');
        $subscriber = new TerminateSubscriber($recorder, new Stats(), new ExternalStats());
        $recorder->add(new Point('gauge', ['value' => 3]));

        // Act
        $subscriber->onMessageDone();
        $recorder->reset();

        // Assert
        static::assertStringStartsWith('gauge,app=test,env=prod value=3i', $listener->receive()[0]);
    }

    public function testUnmatchedRouteIsTaggedAsNone(): void
    {
        // Arrange
        $listener = new UdpListener();
        $subscriber = new TerminateSubscriber(new Recorder($listener->dsn(), 'prod'), new Stats(), new ExternalStats());
        $event = new TerminateEvent($this->createStub(HttpKernelInterface::class), Request::create('/nope'), new Response());

        // Act
        $subscriber->onKernelTerminate($event);

        // Assert
        static::assertStringContainsString(',route=_none,', $listener->receive()[0]);
    }

    public function testRouteAttributeOverridesTheMatchedRoute(): void
    {
        // Arrange
        $listener = new UdpListener();
        $subscriber = new TerminateSubscriber(new Recorder($listener->dsn(), 'prod'), new Stats(), new ExternalStats());
        $request = Request::create('/wp-login.php');
        $request->attributes->set(TerminateSubscriber::ROUTE_ATTRIBUTE, '_blocked');
        $event = new TerminateEvent($this->createStub(HttpKernelInterface::class), $request, new Response('', 403));

        // Act
        $subscriber->onKernelTerminate($event);

        // Assert
        static::assertStringContainsString(',route=_blocked,', $listener->receive()[0]);
    }

    /** @return iterable<string, array{string, array<string, string>, string}> */
    public static function labels(): iterable
    {
        yield 'public page with a language' => ['/de/events', [TerminateSubscriber::LOCALE_ATTRIBUTE => 'de'], ',area=public,locale=de,visitor=bot '];
        yield 'admin page never carries its language' => [
            '/de/admin/member',
            [TerminateSubscriber::LOCALE_ATTRIBUTE => 'de'],
            ',area=admin,locale=none,visitor=bot ',
        ];
        yield 'api' => ['/api/v1/events', [], ',area=api,locale=none,visitor=bot '];
        yield 'path that only starts like the admin' => ['/administration', [], ',area=public,locale=none,visitor=bot '];
        yield 'cached page' => ['/', [TerminateSubscriber::CACHE_ATTRIBUTE => 'miss'], ',area=public,locale=none,visitor=bot,cache=miss '];
        yield 'language nobody validated' => ['/xx/events', ['_locale' => 'xx'], ',area=public,locale=none,visitor=bot '];
    }

    /** @param array<string, string> $attributes */
    #[DataProvider('labels')]
    public function testARequestIsLabelledByAreaLanguageVisitorAndCache(string $path, array $attributes, string $expected): void
    {
        // Arrange
        $listener = new UdpListener();
        $subscriber = new TerminateSubscriber(new Recorder($listener->dsn(), 'prod'), new Stats(), new ExternalStats());
        $request = Request::create($path, server: ['HTTP_USER_AGENT' => 'curl/8.17.0']);
        $request->attributes->add($attributes);
        $event = new TerminateEvent($this->createStub(HttpKernelInterface::class), $request, new Response());

        // Act
        $subscriber->onKernelTerminate($event);

        // Assert
        $line = $listener->receive()[0];
        static::assertStringContainsString($expected, $line);
        static::assertStringNotContainsString('curl', $line);
    }
}
