<?php declare(strict_types=1);

namespace Module\Acknowledgement\Tests\Stub;

use DateTimeImmutable;
use Module\Acknowledgement\Contract\AudienceFilterInterface;
use Override;

final class AudienceFilter implements AudienceFilterInterface
{
    /** @var list<int>|null */
    public ?array $allowed = null;

    #[Override]
    public function filterAudience(int $pageId, array $userIds, DateTimeImmutable $askedAt): array
    {
        return $this->allowed === null ? $userIds : array_values(array_intersect($userIds, $this->allowed));
    }

    #[Override]
    public function concernsEveryone(int $pageId): bool
    {
        return $this->allowed === null;
    }
}
