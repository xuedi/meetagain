<?php declare(strict_types=1);

namespace Module\Task\Tests\Functional;

use DateTimeImmutable;
use Module\Task\Internal\Action\Drain;
use Module\Task\Internal\Action\Requests;
use Module\Task\Internal\Alarms;
use Module\Task\Internal\Message\RunTask;
use Module\Task\Internal\Registry;
use Module\Task\Internal\Repository\ActionRequestRepository;
use Module\Task\Internal\Runner;
use Module\Task\Internal\Trigger;
use Module\Task\Tests\Stub\Action;
use Module\Task\Tests\Stub\WakeableTask;
use Psr\Log\LoggerInterface;
use Redis;
use RedisException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Event\WorkerRunningEvent;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Messenger\Worker;

final class AlarmTest extends KernelTestCase
{
    private MockClock $clock;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->clock = new MockClock(new DateTimeImmutable('2026-12-23 12:00:00'));
        self::getContainer()->get(Redis::class)->del(Alarms::KEY);
    }

    protected function tearDown(): void
    {
        self::getContainer()->get(Redis::class)->del(Alarms::KEY);
        parent::tearDown();
    }

    public function testTheEarlierAlarmWinsWhateverTheOrder(): void
    {
        // Arrange
        $trigger = $this->trigger();
        $trigger->wakeAt(WakeableTask::WAKEABLE, new DateTimeImmutable('2026-12-23 13:00:00'));
        $trigger->wakeAt(WakeableTask::WAKEABLE, new DateTimeImmutable('2026-12-23 12:30:00'));

        // Act
        $trigger->wakeAt(WakeableTask::WAKEABLE, new DateTimeImmutable('2026-12-23 14:00:00'));

        // Assert
        self::assertEquals([WakeableTask::WAKEABLE => new DateTimeImmutable('2026-12-23 12:30:00')], $this->alarms()->all());
    }

    public function testAnAlarmRingsOnceForTwoProcessesAndNotBeforeItsTime(): void
    {
        // Arrange
        $first = $this->trigger();
        $second = $this->trigger();
        $first->wakeAt(WakeableTask::WAKEABLE, new DateTimeImmutable('2026-12-23 12:00:10'));
        $this->look($first);
        $early = $this->sent();
        $this->clock->sleep(10);

        // Act
        $this->look($first);
        $this->look($second);

        // Assert
        self::assertSame([], $early);
        self::assertEquals([new RunTask(WakeableTask::WAKEABLE)], $this->sent());
        self::assertSame([], $this->alarms()->all());
    }

    public function testAProcessLooksAtMostEveryFiveSeconds(): void
    {
        // Arrange
        $trigger = $this->trigger();
        $this->look($trigger);
        $trigger->wakeAt(WakeableTask::WAKEABLE, $this->clock->now());
        $this->clock->sleep(4);

        // Act
        $this->look($trigger);
        $tooEarly = $this->sent();
        $this->clock->sleep(1);
        $this->look($trigger);

        // Assert
        self::assertSame([], $tooEarly);
        self::assertCount(1, $this->sent());
    }

    public function testAnAlarmOfAnUnknownTaskStays(): void
    {
        // Arrange
        $trigger = $this->trigger();
        $trigger->wakeAt('switched-off', $this->clock->now());

        // Act
        $this->look($trigger);

        // Assert
        self::assertSame([], $this->sent());
        self::assertArrayHasKey('switched-off', $this->alarms()->all());
    }

    public function testALostAlarmComesBackWithTheNextRun(): void
    {
        // Arrange
        $due = new DateTimeImmutable('+1 hour')
            ->setTime(12, 0)
            ->modify('+1 day');
        self::getContainer()->get(WakeableTask::class)->due = $due;

        // Act
        self::getContainer()->get(Runner::class)->run(WakeableTask::WAKEABLE);

        // Assert
        self::assertEquals([WakeableTask::WAKEABLE => $due], $this->alarms()->all());
    }

    public function testAnUnreachableValkeyDoesNotBreakTheCaller(): void
    {
        // Arrange
        $redis = $this->createStub(Redis::class);
        $redis->method('zAdd')->willThrowException(new RedisException('gone'));
        $logger = $this->createMock(LoggerInterface::class);

        // Assert
        $logger->expects(self::once())->method('error');

        // Act
        new Alarms($redis, $logger)->set(WakeableTask::WAKEABLE, $this->clock->now());
    }

    public function testTheDrainIsWokenAtTheEndOfTheGracePeriodAndThenOfTheLease(): void
    {
        // Arrange
        $requests = self::getContainer()->get(ActionRequestRepository::class);
        $drain = self::getContainer()->get(Drain::class);
        $request = self::getContainer()->get(Requests::class)->submit(new Action(Action::QUICK, false), [], null);
        $createdAt = $request->getCreatedAt()->setTime(...array_map(intval(...), explode(':', $request->getCreatedAt()->format('H:i:s'))));
        $alarm = $this->alarms()->all()[Drain::IDENTIFIER] ?? null;

        // Act
        $whilePending = $drain->nextDue($createdAt);
        $afterGrace = $drain->nextDue($createdAt->modify('+2 minutes'));
        $request->start($createdAt, $createdAt->modify('+15 minutes'));
        $requests->save($request);
        $whileRunning = $drain->nextDue($createdAt->modify('+2 minutes'));
        $afterLease = $drain->nextDue($createdAt->modify('+15 minutes'));

        // Assert
        self::assertSame($createdAt->modify('+2 minutes')->format('H:i:s'), $alarm?->format('H:i:s'));
        self::assertEquals($createdAt->modify('+2 minutes'), $whilePending);
        self::assertNull($afterGrace);
        self::assertEquals($createdAt->modify('+15 minutes'), $whileRunning);
        self::assertNull($afterLease);
    }

    private function trigger(): Trigger
    {
        return new Trigger(self::getContainer()->get(MessageBusInterface::class), $this->alarms(), self::getContainer()->get(Registry::class), $this->clock);
    }

    private function alarms(): Alarms
    {
        return new Alarms(self::getContainer()->get(Redis::class), $this->createStub(LoggerInterface::class));
    }

    private function look(Trigger $trigger): void
    {
        $trigger->onWorkerRunning(new WorkerRunningEvent(new Worker(['async' => new InMemoryTransport()], new MessageBus()), true));
    }

    /**
     * @return list<object>
     */
    private function sent(): array
    {
        $transport = self::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);

        return array_values(array_map(static fn(Envelope $envelope): object => $envelope->getMessage(), $transport->getSent()));
    }
}
