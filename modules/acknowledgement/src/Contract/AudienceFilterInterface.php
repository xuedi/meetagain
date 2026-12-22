<?php declare(strict_types=1);

namespace Module\Acknowledgement\Contract;

use DateTimeImmutable;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Narrows who is asked to acknowledge a page. A member is asked only when every filter keeps their id.
 */
#[AutoconfigureTag]
interface AudienceFilterInterface
{
    /**
     * @param list<int> $userIds
     * @param DateTimeImmutable $askedAt a member the page came to concern only later was never asked
     * @return list<int>
     */
    public function filterAudience(int $pageId, array $userIds, DateTimeImmutable $askedAt): array;

    /**
     * Whether the page is meant for all members. Only such a page can be mandatory.
     */
    public function concernsEveryone(int $pageId): bool;
}
