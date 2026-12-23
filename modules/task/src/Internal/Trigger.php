<?php declare(strict_types=1);

namespace Module\Task\Internal;

use DateTimeImmutable;
use Module\Task\Contract\TriggerInterface;
use Module\Task\Internal\Message\RunTask;
use Override;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\Event\WorkerRunningEvent;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\TransportNamesStamp;

class Trigger implements TriggerInterface
{
    private const int LOOK_EVERY_SECONDS = 5;

    private int $lastLook = 0;

    public function __construct(
        private readonly MessageBusInterface $bus,
        private readonly Alarms $alarms,
        private readonly Registry $registry,
        private readonly ClockInterface $clock,
    ) {}

    #[Override]
    public function runSoon(string $identifier): void
    {
        $this->bus->dispatch(new RunTask($identifier), [new TransportNamesStamp([ScheduleProvider::OFFLOAD_TRANSPORT])]);
    }

    #[Override]
    public function wakeAt(string $identifier, DateTimeImmutable $when): void
    {
        $this->alarms->set($identifier, $when);
    }

    #[AsEventListener]
    public function onWorkerRunning(WorkerRunningEvent $event): void
    {
        $now = $this->clock->now();
        if (($now->getTimestamp() - $this->lastLook) < self::LOOK_EVERY_SECONDS) {
            return;
        }

        $this->lastLook = $now->getTimestamp();
        foreach ($this->alarms->due($now) as $identifier) {
            if ($this->registry->find($identifier) !== null && $this->alarms->take($identifier)) {
                $this->runSoon($identifier);
            }
        }
    }
}
