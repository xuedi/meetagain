<?php declare(strict_types=1);

namespace App\Service\Member;

use App\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Says who decides about a restriction and lifts it. The first manager that lets the actor decide acts; a restriction
 * nobody manages ends only when the member settles it.
 */
#[AutoconfigureTag]
interface RestrictionManagerInterface
{
    public function mayDecide(User $actor, User $member, Restriction $restriction): bool;

    /**
     * @throws ActionException when nothing restricts the member any more
     */
    public function lift(User $actor, User $member, Restriction $restriction): void;
}
