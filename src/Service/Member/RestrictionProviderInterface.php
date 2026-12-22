<?php declare(strict_types=1);

namespace App\Service\Member;

use App\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag]
interface RestrictionProviderInterface
{
    /**
     * Every reason this provider knows for the member to be read-only, here or elsewhere.
     *
     * @return list<Restriction>
     */
    public function getRestrictions(User $user): array;
}
