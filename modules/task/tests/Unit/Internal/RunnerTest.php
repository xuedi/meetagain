<?php declare(strict_types=1);

namespace Module\Task\Tests\Unit\Internal;

use App\Metrics\Dbal\Stats as QueryStats;
use App\Metrics\Http\Stats as ExternalStats;
use App\Metrics\Recorder;
use DateTimeImmutable;
use Module\Task\Contract\Cadence;
use Module\Task\Contract\Result;
use Module\Task\Contract\Status;
use Module\Task\Contract\TaskInterface;
use Module\Task\Internal\Alarms;
use Module\Task\Internal\Entity\Run;
use Module\Task\Internal\Registry;
use Module\Task\Internal\Repository\RunRepository;
use Module\Task\Internal\Runner;
use Module\Task\Tests\Stub\Task;
use Module\Task\Tests\Stub\WakeableTask;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Tests\Module\UdpListener;

final class RunnerTest extends TestCase
{
    public function testASuccessfulRunIsRecordedWithItsResult(): void
    {
        // Arrange
        $recorded = [];
        $runner = $this->runner(new Task(), $recorded, $this->createStub(LoggerInterface::class));

        // Act
        $result = $runner->run(Task::IDENTIFIER);

        // Assert
        self::assertSame(Status::ok, $result->status);
        self::assertCount(1, $recorded);
        self::assertSame(Task::IDENTIFIER, $recorded[0]->getIdentifier());
        self::assertSame(Status::ok, $recorded[0]->getStatus());
        self::assertSame('run 1', $recorded[0]->getMessage());
        self::assertSame('2026-10-17 12:00:00', $recorded[0]->getStartedAt()->format('Y-m-d H:i:s'));
    }

    public function testAThrowingTaskIsRecordedAsAnExceptionAndLogged(): void
    {
        // Arrange
        $task = new Task();
        $task->failWith = 'provider down';
        $recorded = [];
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');
        $runner = $this->runner($task, $recorded, $logger);

        // Act
        $result = $runner->run(Task::IDENTIFIER);

        // Assert
        self::assertSame(Status::exception, $result->status);
        self::assertSame('provider down', $result->message);
        self::assertSame(Status::exception, $recorded[0]->getStatus());
    }

    public function testAnUnknownIdentifierRecordsNothing(): void
    {
        // Arrange
        $recorded = [];
        $runner = $this->runner(new Task(), $recorded, $this->createStub(LoggerInterface::class));

        // Act
        $result = $runner->run('missing');

        // Assert
        self::assertSame(Status::error, $result->status);
        self::assertSame([], $recorded);
    }

    public function testARunReportsOnlyTheExternalTimeItCausedItself(): void
    {
        // Arrange
        $listener = new UdpListener();
        $metrics = new Recorder($listener->dsn(), 'test');
        $externalStats = new ExternalStats();
        $externalStats->record(900);
        $task = $this->createStub(TaskInterface::class);
        $task->method('getIdentifier')->willReturn('calls-a-service');
        $task->method('getCadence')->willReturn(new Cadence('* * * * *'));
        $task->method('run')->willReturnCallback(static function () use ($externalStats): Result {
            $externalStats->record(40);

            return new Result(Status::ok, 'done');
        });
        $recorded = [];

        // Act
        $this->runner($task, $recorded, $this->createStub(LoggerInterface::class), $metrics, $externalStats)->run('calls-a-service');
        $metrics->flush();

        // Assert
        $line = $listener->receive()[0];
        self::assertStringContainsString('external_ms=40', $line);
        self::assertStringContainsString('db_ms=0', $line);
    }

    /** @return iterable<string, array{string, string}> */
    public static function provideDueTimes(): iterable
    {
        yield 'a time well ahead is kept' => ['2026-10-17 14:30:00', '2026-10-17 14:30:00'];
        yield 'a time too close keeps a minute after the run' => ['2026-10-17 12:00:05', '2026-10-17 12:01:00'];
    }

    #[DataProvider('provideDueTimes')]
    public function testTheNextAlarmFollowsTheTaskAndLeavesAMinute(string $due, string $expected): void
    {
        // Arrange
        $task = new WakeableTask();
        $task->due = new DateTimeImmutable($due);
        $alarms = $this->createMock(Alarms::class);
        $alarms->expects(self::once())->method('set')->with(WakeableTask::WAKEABLE, new DateTimeImmutable($expected));
        $recorded = [];

        // Act
        $this->runner($task, $recorded, $this->createStub(LoggerInterface::class), alarms: $alarms)->run(WakeableTask::WAKEABLE);

        // Assert
        self::assertEquals(new DateTimeImmutable('2026-10-17 12:00:00'), $task->askedAfter);
    }

    public function testATaskWithNothingWaitingSetsNoAlarm(): void
    {
        // Arrange
        $alarms = $this->createMock(Alarms::class);
        $alarms->expects(self::never())->method('set');
        $recorded = [];

        // Act
        $this->runner(new WakeableTask(), $recorded, $this->createStub(LoggerInterface::class), alarms: $alarms)->run(WakeableTask::WAKEABLE);

        // Assert
        self::assertCount(1, $recorded);
    }

    public function testATaskThatCannotSayWhenItIsDueKeepsItsResult(): void
    {
        // Arrange
        $task = new WakeableTask();
        $task->nextDueFails = true;
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');
        $recorded = [];

        // Act
        $result = $this->runner($task, $recorded, $logger)->run(WakeableTask::WAKEABLE);

        // Assert
        self::assertSame(Status::ok, $result->status);
        self::assertCount(1, $recorded);
    }

    public function testARunThatFindsAnotherUnderWayIsPostponedAndNotRecorded(): void
    {
        // Arrange
        $locks = new LockFactory(new InMemoryStore());
        $other = $locks->createLock(Runner::LOCK_PREFIX . Task::IDENTIFIER);
        $other->acquire();
        $alarms = $this->createMock(Alarms::class);
        $alarms->expects(self::once())->method('set')->with(Task::IDENTIFIER, new DateTimeImmutable('2026-10-17 12:00:10'));
        $task = new Task();
        $recorded = [];

        // Act
        $result = $this->runner($task, $recorded, $this->createStub(LoggerInterface::class), alarms: $alarms, locks: $locks)->run(Task::IDENTIFIER);

        // Assert
        self::assertSame(Status::warning, $result->status);
        self::assertStringContainsString('still under way', $result->message);
        self::assertSame(0, $task->runs);
        self::assertSame([], $recorded);
    }

    public function testTheLockIsFreeAgainAfterAFailedRun(): void
    {
        // Arrange
        $task = new Task();
        $task->failWith = 'broke';
        $recorded = [];
        $runner = $this->runner($task, $recorded, $this->createStub(LoggerInterface::class));
        $runner->run(Task::IDENTIFIER);

        // Act
        $runner->run(Task::IDENTIFIER);

        // Assert
        self::assertSame(2, $task->runs);
    }

    /**
     * @param list<Run> $recorded
     */
    private function runner(
        TaskInterface $task,
        array &$recorded,
        LoggerInterface $logger,
        ?Recorder $metrics = null,
        ?ExternalStats $externalStats = null,
        ?Alarms $alarms = null,
        ?LockFactory $locks = null,
    ): Runner {
        $repository = $this->createStub(RunRepository::class);
        $repository
            ->method('record')
            ->willReturnCallback(static function (Run $run) use (&$recorded): void {
                $recorded[] = $run;
            });

        return new Runner(
            new Registry([$task]),
            $repository,
            new MockClock(new DateTimeImmutable('2026-10-17 12:00:00')),
            $logger,
            $metrics ?? new Recorder(null, 'test'),
            new QueryStats(),
            $externalStats ?? new ExternalStats(),
            $locks ?? new LockFactory(new InMemoryStore()),
            $alarms ?? $this->createStub(Alarms::class),
        );
    }
}
