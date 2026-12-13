<?php declare(strict_types=1);

namespace Plugin\Fediverse\Tests\Unit\Controller;

use App\Service\Config\ConfigService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Plugin\Fediverse\ActivityPub\Actor;
use Plugin\Fediverse\Controller\NodeInfoController;
use Plugin\Fediverse\Service\AccountService;
use Symfony\Component\HttpFoundation\Request;

class NodeInfoControllerTest extends TestCase
{
    private const string HOST = 'events.example';

    /**
     * @return iterable<string, array{0: ?string, 1: string}>
     */
    public static function versionProvider(): iterable
    {
        yield 'the release version the image was built as' => ['1.7.1-88d3169', '1.7.1-88d3169'];
        yield 'the plugin version when the variable is unset' => [null, '0.1'];
        yield 'the plugin version when the variable is empty' => ['', '0.1'];
    }

    #[DataProvider('versionProvider')]
    public function testSoftwareNamesItsVersionRepositoryAndHomepage(?string $displayVersion, string $expected): void
    {
        // Arrange
        $controller = $this->controller($displayVersion);

        // Act
        $response = $controller->show(Request::create('https://' . self::HOST . '/fediverse/nodeinfo/2.1'));

        // Assert
        $document = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        static::assertSame(
            [
                'name' => 'meetagain',
                'version' => $expected,
                'repository' => NodeInfoController::REPOSITORY,
                'homepage' => NodeInfoController::HOMEPAGE,
            ],
            $document['software'],
        );
    }

    private function controller(?string $displayVersion): NodeInfoController
    {
        $accounts = $this->createStub(AccountService::class);
        $accounts->method('countLive')->willReturn(1);
        $actor = $this->createStub(Actor::class);
        $actor->method('accountHost')->willReturn(self::HOST);
        $config = $this->createStub(ConfigService::class);
        $config->method('getSiteName')->willReturn('Events');

        return new NodeInfoController($accounts, $actor, $config, ['fediverse' => ['version' => '0.1']], $displayVersion);
    }
}
