<?php declare(strict_types=1);

namespace Module\Task\Contract;

use DateTimeImmutable;

interface WakeableInterface extends TaskInterface
{
    public function nextDue(DateTimeImmutable $after): ?DateTimeImmutable;
}
