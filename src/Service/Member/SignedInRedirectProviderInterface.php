<?php declare(strict_types=1);

namespace App\Service\Member;

use App\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Names the path an already signed-in user is sent to when they open the login or registration page. The first
 * implementation returning a non-null path wins; without one, the page's own redirect target or the profile is used.
 */
#[AutoconfigureTag]
interface SignedInRedirectProviderInterface
{
    public function redirectPath(User $user): ?string;
}
