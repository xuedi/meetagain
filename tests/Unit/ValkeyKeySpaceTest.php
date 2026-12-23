<?php declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Redis;
use Tests\ValkeyKeySpace;

class ValkeyKeySpaceTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $server;

    protected function setUp(): void
    {
        $this->server = $_SERVER;
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
    }

    #[DataProvider('provideCheckoutsAndWorkers')]
    public function testEveryCheckoutAndWorkerHasItsOwnPrefix(string $database, string $worker, string $expected): void
    {
        // Arrange
        $_SERVER['DATABASE_URL'] = sprintf('mysql://db:3306/%s?charset=utf8mb4', $database);
        $_SERVER['TEST_TOKEN'] = $worker;
        $redis = $this->createMock(Redis::class);

        // Assert
        $redis->expects($this->once())->method('setOption')->with(Redis::OPT_PREFIX, $expected);

        // Act
        ValkeyKeySpace::configure($redis);
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2: string}>
     */
    public static function provideCheckoutsAndWorkers(): iterable
    {
        yield 'single process' => ['meetAgain', '', 'test-meetAgain:'];
        yield 'parallel worker' => ['meetAgain', '1', 'test-meetAgain1:'];
        yield 'another checkout' => ['meetAgain_testrel', '1', 'test-meetAgain_testrel1:'];
    }
}
