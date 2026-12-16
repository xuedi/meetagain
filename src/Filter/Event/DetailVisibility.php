<?php declare(strict_types=1);

namespace App\Filter\Event;

use App\Entity\Event;
use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

readonly class DetailVisibility
{
    /**
     * @param iterable<EventDetailVisibilityFilterInterface> $filters
     */
    public function __construct(
        private Security $security,
        #[AutowireIterator(EventDetailVisibilityFilterInterface::class)]
        private iterable $filters = [],
    ) {}

    public function isVisible(Event $event): bool
    {
        if ($this->security->isGranted('ROLE_ADMIN')) {
            return true;
        }

        $viewer = $this->security->getUser();

        return $this->passes($event, $viewer instanceof User ? $viewer : null);
    }

    public function isVisibleToGuests(Event $event): bool
    {
        return $this->passes($event, null);
    }

    private function passes(Event $event, ?User $viewer): bool
    {
        foreach ($this->filters as $filter) {
            if (!$filter->isDetailVisible($event, $viewer)) {
                return false;
            }
        }

        return true;
    }
}
