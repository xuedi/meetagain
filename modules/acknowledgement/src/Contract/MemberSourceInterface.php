<?php declare(strict_types=1);

namespace Module\Acknowledgement\Contract;

use DateTimeImmutable;

/**
 * Names the active members who had registered at a moment.
 */
interface MemberSourceInterface
{
    /**
     * @param list<int>|null $among
     * @return list<int>
     */
    public function activeIdsRegisteredBefore(DateTimeImmutable $moment, ?array $among = null): array;
}
