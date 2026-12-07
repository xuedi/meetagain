<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Activity\ActivityService;
use App\Entity\Event;
use App\Entity\User;
use App\Filter\Event\EventFilterService;
use App\Repository\EventRepository;
use App\Service\Config\LanguageService;
use App\Service\Security\ContentSanitizer;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Activity\Messages\AssemblyChanged;
use Plugin\Association\Activity\Messages\MotionChanged;
use Plugin\Association\Entity\AgendaItem;
use Plugin\Association\Entity\Assembly;
use Plugin\Association\Entity\Body;
use Plugin\Association\Entity\MotionState;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Repository\AssemblyRepository;
use Plugin\Association\Repository\MotionRepository;
use Symfony\Component\Clock\ClockInterface;

readonly class AssemblyService
{
    public const int EVENT_HORIZON_MONTHS = 24;

    public function __construct(
        private AssemblyRepository $assemblies,
        private MotionRepository $motions,
        private EventRepository $events,
        private EventFilterService $eventFilter,
        private LanguageService $languages,
        private ContentSanitizer $sanitizer,
        private ActivityService $activity,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {}

    public function now(): DateTimeImmutable
    {
        return $this->clock->now();
    }

    /**
     * @return list<Assembly>
     */
    public function all(Organization $organization, ?Body $body = null): array
    {
        return $this->assemblies->findForOrganization($organization, $body);
    }

    public function find(Organization $organization, int $id): ?Assembly
    {
        return $this->assemblies->findOneOfOrganization($organization, $id);
    }

    public function draft(Organization $organization, string $locale, Body $body = Body::Members): Assembly
    {
        return new Assembly($organization, $locale, $this->clock->now(), $body);
    }

    public function nextConvened(Organization $organization, Body $body = Body::Members): ?Assembly
    {
        return $this->assemblies->findNextConvened($organization, $this->clock->now(), $body);
    }

    /**
     * @return list<Assembly>
     */
    public function openCirculars(Organization $organization, Body $body): array
    {
        return $this->assemblies->findOpenCirculars($organization, $body);
    }

    public function forEvent(Organization $organization, int $eventId): ?Assembly
    {
        $assembly = $this->assemblies->findOneForEvent($eventId);
        $ours = $assembly?->getOrganization()->getId() === $organization->getId();

        return $ours && $assembly?->isGeneralMeeting() === true ? $assembly : null;
    }

    /**
     * @return array<string, string>
     */
    public function localeChoices(): array
    {
        $choices = [];
        foreach ($this->languages->getFilteredEnabledLanguages() as $language) {
            $choices[$language->getName()] = $language->getCode();
        }

        return $choices;
    }

    /**
     * @return list<Event>
     */
    public function eventChoices(Organization $organization, Assembly $assembly): array
    {
        $now = $this->clock->now();
        $restrictTo = $this->eventFilter->getEventIdFilter()->getEventIds();
        $taken = array_flip($this->assemblies->findEventIds($organization));
        $current = $assembly->getEvent()?->getId();

        $choices = [];
        foreach ($this->events->findUpcomingEventsWithinRange($now, $now->modify(sprintf('+%d months', self::EVENT_HORIZON_MONTHS)), $restrictTo) as $event) {
            $id = (int) $event->getId();
            if ($id === $current || !isset($taken[$id])) {
                $choices[] = $event;
            }
        }

        return $choices;
    }

    public function mayUseEvent(Organization $organization, Assembly $assembly, Event $event): bool
    {
        foreach ($this->eventChoices($organization, $assembly) as $choice) {
            if ($choice->getId() === $event->getId()) {
                return $this->eventFilter->isEventAccessible((int) $event->getId());
            }
        }

        return false;
    }

    public function save(Assembly $assembly, ?User $actor): void
    {
        $change = $assembly->getId() === null ? AssemblyChanged::CREATED : AssemblyChanged::UPDATED;
        $assembly->setTitle(trim($this->sanitizer->toPlainText($assembly->getTitle())));
        $instructions = trim($this->sanitizer->toPlainText((string) $assembly->getAccessInstructions()));
        $assembly->setAccessInstructions($instructions === '' || !$assembly->getForm()->isOnline() ? null : $instructions);
        $this->normalise($assembly);
        $this->entityManager->persist($assembly);
        $this->entityManager->flush();
        $this->log($assembly, $change, $actor);
    }

    public function delete(Assembly $assembly, ?User $actor): bool
    {
        if (!$assembly->isDraft()) {
            return false;
        }

        $this->log($assembly, AssemblyChanged::DELETED, $actor);
        $this->releaseMotions($assembly, $actor);
        $this->entityManager->remove($assembly);
        $this->entityManager->flush();

        return true;
    }

    public function addAgendaItem(Assembly $assembly, string $title, ?string $description): bool
    {
        $title = trim($this->sanitizer->toPlainText($title));
        $description = trim($this->sanitizer->toPlainText((string) $description));
        $full = $assembly->isCircular() && $assembly->getAgenda() !== [];
        if (!$assembly->isDraft() || $title === '' || $full) {
            return false;
        }

        $assembly->addAgendaItem(new AgendaItem($assembly, count($assembly->getAgenda()) + 1, $title, $description === '' ? null : $description));
        $this->entityManager->flush();

        return true;
    }

    public function removeAgendaItem(Assembly $assembly, int $itemId): bool
    {
        $item = $this->agendaItem($assembly, $itemId);
        if (!$assembly->isDraft() || $item === null || $item->isSupplement()) {
            return false;
        }

        $this->detachAgendaItem($assembly, $item);
        $this->entityManager->flush();

        return true;
    }

    public function detachAgendaItem(Assembly $assembly, AgendaItem $item): void
    {
        $item->getMotion()?->reopen();
        $assembly->removeAgendaItem($item);
        $this->renumber(array_values(array_filter($assembly->getAgenda(), static fn(AgendaItem $other): bool => $other !== $item)));
    }

    public function releaseMotions(Assembly $assembly, ?User $actor): void
    {
        $released = [];
        foreach ($this->motions->findForAssembly($assembly) as $motion) {
            if ($motion->isReceived() || $motion->isAdmitted()) {
                $motion->returnToInbox();
                $released[] = $motion;
            }
        }
        $this->entityManager->flush();
        foreach ($released as $motion) {
            $this->activity->log(MotionChanged::TYPE, $actor, [
                'motion_id' => $motion->getId(),
                'number' => $motion->getNumber(),
                'change' => MotionChanged::RETURNED,
            ]);
        }
    }

    public function undecidedMotions(Assembly $assembly): int
    {
        $count = $this->motions->countReceivedInInbox($assembly->getOrganization());
        foreach ($this->motions->findForAssembly($assembly) as $motion) {
            if ($motion->getState() === MotionState::Received) {
                ++$count;
            }
        }

        return $count;
    }

    public function moveAgendaItem(Assembly $assembly, int $itemId, int $offset): bool
    {
        $agenda = $assembly->getAgenda();
        $item = $this->agendaItem($assembly, $itemId);
        $index = $item === null ? false : array_search($item, $agenda, true);
        $target = $index === false ? -1 : $index + $offset;
        $isSupplement = $item !== null && $item->isSupplement();
        if (!$assembly->isDraft() || $index === false || !isset($agenda[$target]) || $isSupplement) {
            return false;
        }

        [$agenda[$index], $agenda[$target]] = [$agenda[$target], $agenda[$index]];
        $this->renumber($agenda);
        $this->entityManager->flush();

        return true;
    }

    public function log(Assembly $assembly, string $change, ?User $actor): void
    {
        $this->activity->log(AssemblyChanged::TYPE, $actor, [
            'assembly_id' => $assembly->getId(),
            'change' => $change,
        ]);
    }

    private function normalise(Assembly $assembly): void
    {
        $place = trim($this->sanitizer->toPlainText((string) $assembly->getPlace()));
        $wording = trim($this->sanitizer->toPlainText((string) $assembly->getCircularWording()));
        $circular = $assembly->isCircular();
        if (!$assembly->isGeneralMeeting()) {
            $assembly->setEvent(null);
        }
        $assembly->setStartsAt($assembly->isBoard() && !$circular ? $assembly->getStartsAt() : null);
        $assembly->setPlace($assembly->isBoard() && !$circular && $place !== '' ? mb_substr($place, 0, 191) : null);
        $assembly->setRespondBy($circular ? $assembly->getRespondBy() : null);
        $assembly->setCircularKind($circular ? $assembly->getCircularKind() : null);
        $assembly->setCircularWording($circular && $wording !== '' ? $wording : null);
    }

    private function agendaItem(Assembly $assembly, int $itemId): ?AgendaItem
    {
        foreach ($assembly->getAgenda() as $item) {
            if ($item->getId() === $itemId) {
                return $item;
            }
        }

        return null;
    }

    /**
     * @param list<AgendaItem> $agenda
     */
    private function renumber(array $agenda): void
    {
        foreach ($agenda as $index => $item) {
            $item->setPosition($index + 1);
        }
    }
}
