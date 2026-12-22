<?php declare(strict_types=1);

namespace App\Service\Support;

use App\Entity\User;
use App\Enum\UserRole;
use App\Service\Member\Restriction;
use App\Service\Member\RestrictionManagerInterface;
use App\Service\Member\Restrictions;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final readonly class RestrictionCases
{
    /**
     * @param iterable<RestrictionManagerInterface> $managers
     */
    public function __construct(
        private Restrictions $restrictions,
        private RestrictionConversation $conversation,
        private ThreadService $threads,
        #[AutowireIterator(RestrictionManagerInterface::class)]
        private iterable $managers,
    ) {}

    /**
     * @return list<RestrictionCase> what the actor decides about; an admin also sees what only the member can settle
     */
    public function of(User $actor, User $member): array
    {
        $cases = [];
        foreach ($this->restrictions->of($member) as $restriction) {
            $mayDecide = $this->manager($actor, $member, $restriction) !== null;
            if (!$mayDecide && $actor->getRole() !== UserRole::Admin) {
                continue;
            }
            $cases[] = new RestrictionCase($restriction, $mayDecide, $this->conversation->messages($member, $restriction));
        }

        return $cases;
    }

    public function mayDecide(User $actor, User $member, string $restrictionId): bool
    {
        $restriction = $this->find($member, $restrictionId);

        return $restriction !== null && $this->manager($actor, $member, $restriction) !== null;
    }

    /**
     * @return bool false when the member has not written yet
     */
    public function answer(User $actor, User $member, string $restrictionId, string $message): bool
    {
        $restriction = $this->find($member, $restrictionId);
        $request = $restriction === null ? null : $this->conversation->newestRequest($member, $restriction);
        if ($request === null) {
            return false;
        }

        $this->threads->answer($request, $message, $actor);

        return true;
    }

    public function lift(User $actor, User $member, string $restrictionId): void
    {
        $restriction = $this->find($member, $restrictionId);
        if ($restriction !== null) {
            $this->manager($actor, $member, $restriction)?->lift($actor, $member, $restriction);
        }
    }

    private function find(User $member, string $restrictionId): ?Restriction
    {
        foreach ($this->restrictions->of($member) as $restriction) {
            if ($restriction->id === $restrictionId) {
                return $restriction;
            }
        }

        return null;
    }

    private function manager(User $actor, User $member, Restriction $restriction): ?RestrictionManagerInterface
    {
        foreach ($this->managers as $manager) {
            if ($manager->mayDecide($actor, $member, $restriction)) {
                return $manager;
            }
        }

        return null;
    }
}
