<?php declare(strict_types=1);

namespace App\Service\Member;

use App\Repository\UserRepository;
use DateTimeImmutable;
use Module\Acknowledgement\Contract\MemberSourceInterface;
use Override;

final readonly class Roster implements MemberSourceInterface
{
    public function __construct(
        private UserRepository $users,
    ) {}

    #[Override]
    public function activeIdsRegisteredBefore(DateTimeImmutable $moment, ?array $among = null): array
    {
        return $this->users->findActiveIdsRegisteredBefore($moment, $among);
    }
}
