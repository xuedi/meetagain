<?php declare(strict_types=1);

namespace App\Service\Member;

use App\Entity\User;
use App\Enum\UserRole;
use Override;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Service\ResetInterface;

class Restrictions implements ResetInterface
{
    /** @var array<int, list<Restriction>> */
    private array $memo = [];

    /**
     * @param iterable<RestrictionProviderInterface> $providers
     */
    public function __construct(
        #[AutowireIterator(RestrictionProviderInterface::class)]
        private readonly iterable $providers,
    ) {}

    /**
     * @return list<Restriction>
     */
    public function of(User $user): array
    {
        if ($user->getRole() === UserRole::Admin) {
            return [];
        }

        return $this->memo[(int) $user->getId()] ??= $this->collect($user);
    }

    public function areInForce(User $user): bool
    {
        foreach ($this->of($user) as $restriction) {
            if ($restriction->isInForce) {
                return true;
            }
        }

        return false;
    }

    #[Override]
    public function reset(): void
    {
        $this->memo = [];
    }

    /**
     * @return list<Restriction>
     */
    private function collect(User $user): array
    {
        $restrictions = [];
        foreach ($this->providers as $provider) {
            $restrictions = [...$restrictions, ...$provider->getRestrictions($user)];
        }

        return $restrictions;
    }
}
