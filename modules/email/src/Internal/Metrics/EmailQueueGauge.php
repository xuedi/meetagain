<?php declare(strict_types=1);

namespace Module\Email\Internal\Metrics;

use App\Metrics\GaugeInterface;
use App\Metrics\Point;
use DateTimeImmutable;
use Module\Email\Internal\Repository\EmailQueueRepository;

final readonly class EmailQueueGauge implements GaugeInterface
{
    public function __construct(
        private EmailQueueRepository $repository,
    ) {}

    public function collect(): iterable
    {
        $now = new DateTimeImmutable();
        $stats = $this->repository->getDeliveryStats($now->modify('-24 hours'));
        $oldest = $this->repository->findOldestPendingCreatedAt();

        yield new Point('email_queue', [
            'pending' => $this->repository->getPendingCount(),
            'oldest_pending_age_s' => $oldest === null ? 0 : max(0, $now->getTimestamp() - $oldest->getTimestamp()),
            'failed_24h' => $stats['failed'],
            'late_24h' => $stats['late'],
        ]);
    }
}
