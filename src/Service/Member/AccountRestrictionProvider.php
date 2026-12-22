<?php declare(strict_types=1);

namespace App\Service\Member;

use App\Entity\User;
use App\Enum\UserRole;
use Override;

final readonly class AccountRestrictionProvider implements RestrictionProviderInterface, RestrictionManagerInterface
{
    private const string ID = 'account';

    public function __construct(
        private UserService $userService,
    ) {}

    #[Override]
    public function getRestrictions(User $user): array
    {
        if ($user->isRestricted() !== true) {
            return [];
        }

        return [
            new Restriction(
                id: self::ID,
                labelKey: 'restriction.source_account',
                isInForce: true,
                reason: $user->getRestrictionReason(),
                since: $user->getRestrictedAt(),
            ),
        ];
    }

    #[Override]
    public function mayDecide(User $actor, User $member, Restriction $restriction): bool
    {
        return $restriction->id === self::ID && $actor->getRole() === UserRole::Admin;
    }

    #[Override]
    public function lift(User $actor, User $member, Restriction $restriction): void
    {
        $this->userService->liftRestriction($actor, $member);
    }
}
