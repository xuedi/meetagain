<?php declare(strict_types=1);

namespace App\Event;

use App\Entity\Event;
use App\Filter\Event\EventFilterService;
use App\Repository\EventRepository;
use App\Security\Permission\Attribute\PermissionAttribute;
use Module\Ballot\Contract\BallotSubject;
use Module\Ballot\Contract\ElectorateProviderInterface;
use Override;
use Symfony\Bundle\SecurityBundle\Security;

final readonly class LocationBallotElectorate implements ElectorateProviderInterface
{
    public function __construct(
        private EventFilterService $eventFilter,
        private EventRepository $events,
        private Security $security,
    ) {}

    #[Override]
    public function supports(string $purpose): bool
    {
        return $purpose === BallotLocationChoice::PURPOSE;
    }

    #[Override]
    public function mayVote(int $userId, ?BallotSubject $subject): bool
    {
        if ($subject === null || $subject->type !== BallotLocationChoice::SUBJECT_TYPE || !$this->eventFilter->isEventAccessible($subject->id)) {
            return false;
        }

        $event = $this->events->find($subject->id);

        return $event instanceof Event && $this->security->isGranted(PermissionAttribute::EVENT_RSVP, $event);
    }
}
