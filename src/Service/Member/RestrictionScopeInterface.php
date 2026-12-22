<?php declare(strict_types=1);

namespace App\Service\Member;

use App\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Takes over the restrict button of the member page. The first scope that covers the member acts; without one the whole
 * account is restricted, which takes an administrator.
 */
#[AutoconfigureTag]
interface RestrictionScopeInterface
{
    public function covers(User $target): bool;

    /**
     * What the confirm dialog names as the place the restriction holds in.
     */
    public function getName(): string;

    public function isRestricted(User $target): bool;

    /**
     * @throws ActionException when the member cannot be restricted
     */
    public function restrict(User $actor, User $target, string $reason): void;
}
