<?php declare(strict_types=1);

namespace App\Twig;

use App\Entity\User;
use App\Service\Member\Restrictions;
use App\Service\Support\RestrictionCase;
use App\Service\Support\RestrictionCases;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Extension\RuntimeExtensionInterface;

final readonly class RestrictionRuntime implements RuntimeExtensionInterface
{
    public function __construct(
        private Restrictions $restrictions,
        private RestrictionCases $cases,
        private Security $security,
    ) {}

    public function isRestrictedHere(): bool
    {
        $user = $this->security->getUser();

        return $user instanceof User && $this->restrictions->areInForce($user);
    }

    /**
     * @return list<RestrictionCase>
     */
    public function casesOf(User $member): array
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $this->cases->of($user, $member) : [];
    }
}
