<?php declare(strict_types=1);

namespace Module\Task\Contract;

use DateTimeImmutable;

interface TriggerInterface
{
    public function runSoon(string $identifier): void;

    public function wakeAt(string $identifier, DateTimeImmutable $when): void;
}
