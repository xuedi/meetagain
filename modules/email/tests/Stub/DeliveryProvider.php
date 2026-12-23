<?php declare(strict_types=1);

namespace Module\Email\Tests\Stub;

use DateTimeImmutable;
use Module\Email\Contract\DeliveryLog;
use Module\Email\Contract\DeliveryLogCollection;
use Module\Email\Contract\DeliveryLogFilter;
use Module\Email\Contract\DeliveryProviderInterface;
use Override;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: 100)]
final class DeliveryProvider implements DeliveryProviderInterface
{
    /** @var array<string, string> */
    public array $statuses = [];

    /** @var list<DeliveryLogFilter> */
    public array $requests = [];

    #[Override]
    public function getLogs(DeliveryLogFilter $filter): DeliveryLogCollection
    {
        $this->requests[] = $filter;
        $logs = [];
        foreach ($this->statuses as $messageId => $status) {
            if ($filter->statuses === null || in_array($status, $filter->statuses, true)) {
                $logs[] = $this->log((string) $messageId, $status);
            }
        }

        return new DeliveryLogCollection(array_slice($logs, $filter->offset, $filter->size), count($logs), $filter->offset, $filter->size);
    }

    #[Override]
    public function getLogByMessageId(string $messageId): ?DeliveryLog
    {
        return isset($this->statuses[$messageId]) ? $this->log($messageId, $this->statuses[$messageId]) : null;
    }

    #[Override]
    public function isAvailable(): bool
    {
        return true;
    }

    private function log(string $messageId, string $status): DeliveryLog
    {
        $now = new DateTimeImmutable();

        return new DeliveryLog($messageId, $status, 'recipient@module-test.example', $now, $now, null, null);
    }
}
