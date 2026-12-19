<?php declare(strict_types=1);

namespace App\Service\Member;

use App\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag]
interface DeletionBlockerInterface
{
    /**
     * Why the account cannot be deleted yet, optionally with a page that removes the objection, or null when this
     * blocker has no objection.
     */
    public function blockReason(User $user): ?DeletionBlock;
}
