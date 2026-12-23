<?php declare(strict_types=1);

namespace Module\Email\Tests\Unit\Internal\Delivery;

use App\Service\Config\ConfigService;
use DateTimeImmutable;
use Module\Email\Contract\DeliveryLog;
use Module\Email\Contract\DeliveryLogCollection;
use Module\Email\Contract\DeliveryLogFilter;
use Module\Email\Contract\DeliveryProviderInterface;
use Module\Email\Internal\Delivery\ProviderChain;
use Module\Email\Internal\Delivery\StatusSyncService;
use Module\Email\Internal\Repository\EmailQueueRepository;
use Module\Task\Contract\Status;
use Module\Task\Contract\TriggerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Clock\MockClock;

class StatusSyncServiceTest extends TestCase
{
    private const string NOW = '2026-12-23 12:00:00';

    public function testNothingIsReadWithoutAProvider(): void
    {
        // Arrange
        $repo = $this->createMock(EmailQueueRepository::class);
        $repo->expects($this->never())->method('findAwaitingStatus');

        // Act
        $result = $this->makeService($this->provider(available: false), $repo)->syncPending();

        // Assert
        static::assertFalse($result->available);
        static::assertSame([0, 0], [$result->updated, $result->checked]);
    }

    public function testTheListIsReadOverAtMostThreePages(): void
    {
        // Arrange
        $offsets = [];
        $provider = $this->provider(static function (DeliveryLogFilter $filter) use (&$offsets): array {
            if ($filter->statuses !== null) {
                return [];
            }
            $offsets[] = $filter->offset;

            return array_fill(0, $filter->size, self::log('foreign'));
        });
        $repo = $this->createStub(EmailQueueRepository::class);
        $repo->method('findAwaitingStatus')->willReturn(['tx-1' => ['id' => 1, 'sentAt' => new DateTimeImmutable(self::NOW)]]);

        // Act
        $result = $this->makeService($provider, $repo)->syncPending();

        // Assert
        static::assertSame([0, 500, 1000], $offsets);
        static::assertSame([0, 1], [$result->updated, $result->checked]);
    }

    /** @return iterable<string, array{bool, bool, string}> */
    public static function switches(): iterable
    {
        yield 'switched off' => [false, true, 'disabled'];
        yield 'no provider' => [true, false, 'provider unavailable'];
        yield 'on' => [true, true, '0/0 synced'];
    }

    #[DataProvider('switches')]
    public function testTheRunSaysWhetherItAsked(bool $enabled, bool $available, string $message): void
    {
        // Arrange
        $service = $this->makeService($this->provider(available: $available), enabled: $enabled);

        // Act
        $result = $service->run();

        // Assert
        static::assertSame(Status::ok, $result->status);
        static::assertSame($message, $result->message);
    }

    /** @return iterable<string, array{bool, bool}> */
    public static function askingStates(): iterable
    {
        yield 'switched off' => [false, true];
        yield 'no provider' => [true, false];
        yield 'on' => [true, true];
    }

    #[DataProvider('askingStates')]
    public function testASentMailSetsTheAlarmOnlyWhileSomebodyCanBeAsked(bool $enabled, bool $available): void
    {
        // Arrange
        $tasks = $this->createMock(TriggerInterface::class);
        $tasks
            ->expects($enabled && $available ? $this->once() : $this->never())
            ->method('wakeAt')
            ->with(StatusSyncService::IDENTIFIER, new DateTimeImmutable('2026-12-23 12:01:00'));

        // Act
        $this->makeService($this->provider(available: $available), enabled: $enabled, tasks: $tasks)->mailsSent();
    }

    public function testAnErrorIsReported(): void
    {
        // Arrange
        $repo = $this->createStub(EmailQueueRepository::class);
        $repo->method('findAwaitingStatus')->willThrowException(new RuntimeException('database gone'));

        // Act
        $result = $this->makeService($this->provider(), $repo)->run();

        // Assert
        static::assertSame(Status::exception, $result->status);
        static::assertSame('database gone', $result->message);
    }

    /** @param (callable(DeliveryLogFilter): list<DeliveryLog>)|null $logs */
    private function provider(?callable $logs = null, bool $available = true): DeliveryProviderInterface
    {
        $provider = $this->createStub(DeliveryProviderInterface::class);
        $provider->method('isAvailable')->willReturn($available);
        $provider
            ->method('getLogs')
            ->willReturnCallback(static function (DeliveryLogFilter $filter) use ($logs): DeliveryLogCollection {
                $items = $logs === null ? [] : $logs($filter);

                return new DeliveryLogCollection($items, count($items), $filter->offset, $filter->size);
            });

        return $provider;
    }

    private function makeService(
        DeliveryProviderInterface $provider,
        ?EmailQueueRepository $repo = null,
        bool $enabled = true,
        ?TriggerInterface $tasks = null,
    ): StatusSyncService {
        $config = $this->createStub(ConfigService::class);
        $config->method('isEmailDeliverySyncEnabled')->willReturn($enabled);

        return new StatusSyncService(
            new ProviderChain([$provider]),
            $repo ?? $this->createStub(EmailQueueRepository::class),
            $config,
            $tasks ?? $this->createStub(TriggerInterface::class),
            new MockClock(new DateTimeImmutable(self::NOW)),
        );
    }

    private static function log(string $messageId): DeliveryLog
    {
        $now = new DateTimeImmutable(self::NOW);

        return new DeliveryLog($messageId, 'delivered', 'x@y.z', $now, $now, null, null);
    }
}
