<?php declare(strict_types=1);

namespace Module\Email\Internal\Delivery;

use App\Service\Config\ConfigService;
use DateTimeImmutable;
use DateTimeZone;
use Module\Email\Contract\DeliveryLogFilter;
use Module\Email\Internal\Repository\EmailQueueRepository;
use Module\Task\Contract\Cadence;
use Module\Task\Contract\Pace;
use Module\Task\Contract\Result;
use Module\Task\Contract\Status;
use Module\Task\Contract\TriggerInterface;
use Module\Task\Contract\WakeableInterface;
use Symfony\Component\Clock\ClockInterface;
use Throwable;

final readonly class StatusSyncService implements WakeableInterface
{
    public const string IDENTIFIER = 'email-delivery-sync';
    public const array PACE_MINUTES = [1, 5, 15, 60, 180, 720];
    public const int GIVE_UP_DAYS = 5;

    private const int BOUNCE_DAYS = 7;
    private const int PAGE_SIZE = 500;
    private const int MAX_PAGES = 3;
    private const string DELIVERED = 'delivered';
    private const string BOUNCED = 'undelivered';

    public function __construct(
        private ProviderChain $provider,
        private EmailQueueRepository $repo,
        private ConfigService $configService,
        private TriggerInterface $tasks,
        private ClockInterface $clock,
    ) {}

    public function mailsSent(): void
    {
        if (!$this->isAsking()) {
            return;
        }

        $this->tasks->wakeAt(self::IDENTIFIER, $this->clock->now()->modify(sprintf('+%d minutes', self::PACE_MINUTES[0])));
    }

    public function syncPending(): SyncResult
    {
        if (!$this->provider->isAvailable()) {
            return SyncResult::unavailable();
        }

        $now = $this->clock->now();
        $waiting = $this->repo->findAwaitingStatus($now->modify(sprintf('-%d days', self::GIVE_UP_DAYS)));
        $updated = $this->storeStatuses($waiting);
        $corrected = $this->storeLateBounces($now);

        return SyncResult::success($updated + $corrected, count($waiting) + $corrected);
    }

    public function getIdentifier(): string
    {
        return self::IDENTIFIER;
    }

    public function getCadence(): Cadence
    {
        return new Cadence('55 4 * * *', offloaded: true);
    }

    public function getDescription(): string
    {
        return sprintf(
            'Fetches the delivery status of sent emails from the mail provider. After mails went out it asks a minute later, then less and less often for half a day; after that a daily run is the safety check. One request lists the mails of the days in question, and every sent mail still without a final status takes the answer - delivered, undelivered and so on. A mail without an answer after %d days is given up. Every run also asks which mails of the last %d days came back, so a late bounce replaces an earlier "delivered". Whether somebody opened a mail is not stored. It does nothing when delivery sync is switched off in the config or the provider offers no status lookup.',
            self::GIVE_UP_DAYS,
            self::BOUNCE_DAYS,
        );
    }

    public function nextDue(DateTimeImmutable $after): ?DateTimeImmutable
    {
        if (!$this->isAsking()) {
            return null;
        }

        $waiting = $this->repo->findAwaitingStatus($after->modify(sprintf('-%d minutes', max(self::PACE_MINUTES))));

        return new Pace(self::PACE_MINUTES)->next(array_column($waiting, 'sentAt'), $after);
    }

    public function run(): Result
    {
        try {
            if (!$this->configService->isEmailDeliverySyncEnabled()) {
                return new Result(Status::ok, 'disabled');
            }

            $result = $this->syncPending();

            if (!$result->available) {
                return new Result(Status::ok, 'provider unavailable');
            }

            $message = sprintf('%d/%d synced', $result->updated, $result->checked);

            return new Result(Status::ok, $message);
        } catch (Throwable $e) {
            return new Result(Status::exception, $e->getMessage());
        }
    }

    private function isAsking(): bool
    {
        return $this->configService->isEmailDeliverySyncEnabled() && $this->provider->isAvailable();
    }

    /** @param array<string, array{id: int, sentAt: DateTimeImmutable}> $waiting */
    private function storeStatuses(array $waiting): int
    {
        if ($waiting === []) {
            return 0;
        }

        $since = min(array_column($waiting, 'sentAt'))->setTimezone(new DateTimeZone('UTC'));
        $idsByStatus = [];
        $answered = 0;
        for ($page = 0; $page < self::MAX_PAGES && $waiting !== []; $page++) {
            $logs = $this->provider->getLogs(new DeliveryLogFilter(since: $since, offset: $page * self::PAGE_SIZE, size: self::PAGE_SIZE));
            foreach ($logs->items as $log) {
                if (!isset($waiting[$log->messageId])) {
                    continue;
                }

                $idsByStatus[$this->withoutReading($log->status)][] = $waiting[$log->messageId]['id'];
                unset($waiting[$log->messageId]);
                $answered++;
            }
            if (count($logs->items) < self::PAGE_SIZE) {
                break;
            }
        }

        foreach ($idsByStatus as $status => $ids) {
            $this->repo->setProviderStatus($ids, (string) $status);
        }

        return $answered;
    }

    private function storeLateBounces(DateTimeImmutable $now): int
    {
        $since = $now->modify(sprintf('-%d days', self::BOUNCE_DAYS))->setTimezone(new DateTimeZone('UTC'));
        $logs = $this->provider->getLogs(new DeliveryLogFilter(statuses: [self::BOUNCED], since: $since, size: self::PAGE_SIZE));
        $messageIds = [];
        foreach ($logs->items as $log) {
            if ($log->status === self::BOUNCED && $log->messageId !== '') {
                $messageIds[] = $log->messageId;
            }
        }

        return $this->repo->correctProviderStatus($messageIds, self::BOUNCED);
    }

    private function withoutReading(string $status): string
    {
        return str_starts_with($status, 'opened') || str_starts_with($status, 'clicked') ? self::DELIVERED : $status;
    }
}
