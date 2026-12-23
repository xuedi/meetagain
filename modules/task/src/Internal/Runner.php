<?php declare(strict_types=1);

namespace Module\Task\Internal;

use App\Metrics\Dbal\Stats as QueryStats;
use App\Metrics\Http\Stats as ExternalStats;
use App\Metrics\Point;
use App\Metrics\Recorder;
use DateTimeImmutable;
use Module\Task\Contract\Result;
use Module\Task\Contract\Status;
use Module\Task\Contract\TaskInterface;
use Module\Task\Contract\WakeableInterface;
use Module\Task\Internal\Entity\Run;
use Module\Task\Internal\Message\RunTask;
use Module\Task\Internal\Repository\RunRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Throwable;

#[AsMessageHandler]
readonly class Runner
{
    public const int LEASE_SECONDS = 900;
    public const string LOCK_PREFIX = 'task-run-';

    private const int POSTPONE_SECONDS = 10;
    private const int MINIMUM_GAP_SECONDS = 60;
    private const int BYTES_PER_MB = 1_048_576;

    public function __construct(
        private Registry $registry,
        private RunRepository $runRepository,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        private Recorder $metrics,
        private QueryStats $queryStats,
        private ExternalStats $externalStats,
        private LockFactory $locks,
        private Alarms $alarms,
    ) {}

    public function __invoke(RunTask $message): void
    {
        $this->run($message->identifier);
    }

    public function run(string $identifier): Result
    {
        $task = $this->registry->find($identifier);
        if ($task === null) {
            $this->logger->error('Scheduled task {identifier} is not registered', ['identifier' => $identifier]);

            return new Result(Status::error, sprintf('No task is registered as "%s".', $identifier));
        }

        $lock = $this->locks->createLock(self::LOCK_PREFIX . $identifier, self::LEASE_SECONDS, autoRelease: false);
        if (!$lock->acquire()) {
            $this->alarms->set($identifier, $this->clock->now()->modify(sprintf('+%d seconds', self::POSTPONE_SECONDS)));

            return new Result(Status::warning, sprintf('Another run of "%s" is still under way. This one was postponed by a few seconds.', $identifier));
        }

        try {
            return $this->runLocked($identifier, $task);
        } finally {
            $lock->release();
        }
    }

    private function runLocked(string $identifier, TaskInterface $task): Result
    {
        $startedAt = $this->clock->now();
        memory_reset_peak_usage();
        $dbMsBefore = $this->queryStats->getMilliseconds();
        $externalMsBefore = $this->externalStats->getMilliseconds();
        $start = (int) hrtime(true);
        try {
            $result = $task->run();
        } catch (Throwable $exception) {
            $this->logger->error('Task {identifier} failed: {message}', [
                'identifier' => $identifier,
                'message' => $exception->getMessage(),
                'exception' => $exception,
            ]);
            $result = new Result(Status::exception, $exception->getMessage());
        }
        $durationMs = intdiv((int) hrtime(true) - $start, 1_000_000);
        $dbMs = round($this->queryStats->getMilliseconds() - $dbMsBefore, 1);
        $externalMs = round($this->externalStats->getMilliseconds() - $externalMsBefore, 1);

        $this->runRepository->record(new Run($identifier, $startedAt, $durationMs, $result->status, $result->message, (string) gethostname()));
        $this->metrics->add(
            new Point(
                'task_run',
                [
                    'duration_ms' => $durationMs,
                    'memory_peak_mb' => round(memory_get_peak_usage(true) / self::BYTES_PER_MB, 1),
                    'db_ms' => $dbMs,
                    'external_ms' => $externalMs,
                ],
                ['task' => $identifier, 'status' => $result->status->value],
            ),
        );
        if ($task instanceof WakeableInterface) {
            $this->setNextAlarm($task, $startedAt);
        }

        return $result;
    }

    private function setNextAlarm(WakeableInterface $task, DateTimeImmutable $startedAt): void
    {
        try {
            $due = $task->nextDue($startedAt);
        } catch (Throwable $exception) {
            $this->logger->error('Task {identifier} could not say when it is due next: {message}', [
                'identifier' => $task->getIdentifier(),
                'message' => $exception->getMessage(),
                'exception' => $exception,
            ]);

            return;
        }

        if ($due !== null) {
            $earliest = $this->clock->now()->modify(sprintf('+%d seconds', self::MINIMUM_GAP_SECONDS));
            $this->alarms->set($task->getIdentifier(), max($due, $earliest));
        }
    }
}
