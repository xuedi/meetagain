<?php declare(strict_types=1);

namespace App\Service\Event;

use App\Activity\ActivityService;
use App\Activity\Messages\AdminEventEdited;
use App\Comment\CommentService;
use App\Comment\EventTargetProvider;
use App\Emails\Types\NotificationEventCanceledEmail;
use App\Entity\Event;
use App\Entity\EventItemAssociation;
use App\Entity\EventTranslation;
use App\Entity\Host;
use App\Entity\Location;
use App\Entity\User;
use App\EntityActionDispatcher;
use App\Enum\EntityAction;
use App\Enum\EventRsvpFilter;
use App\Enum\EventSortFilter;
use App\Enum\EventStatus;
use App\Enum\EventTileLocation;
use App\Enum\EventTimeFilter;
use App\Enum\EventType;
use App\Event\ChangeTarget;
use App\Item\AssociationService;
use App\Item\AttachControl;
use App\Item\Ballot\Purpose;
use App\Item\TypeRegistry;
use App\Plugin;
use App\Repository\EventRepository;
use App\Service\Config\PluginService;
use App\ValueObject\RealignmentPlan;
use App\ValueObject\RealignmentResult;
use App\ValueObject\ScheduleChange;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;
use Module\Ballot\Contract\BallotInterface;
use Module\Ballot\Contract\BallotSubject;
use Module\Proposal\Contract\Change\ChangeInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

readonly class EventService
{
    private const string GENERIC_ITEM_HEADING_KEY = 'item.heading';
    private const string CANCEL_NOTICE_WINDOW = '-1 day';

    public function __construct(
        private EventRepository $repo,
        private EntityManagerInterface $em,
        private NotificationEventCanceledEmail $notificationEventCanceledEmail,
        private PluginService $pluginService,
        private RecurringService $recurringEventService,
        private AssociationService $itemAssociationService,
        private TypeRegistry $itemTypeRegistry,
        #[AutowireIterator(Plugin::class)]
        private iterable $plugins,
        #[AutowireIterator(ImageBoxProviderInterface::class)]
        private iterable $imageBoxProviders,
        private CommentService $commentService,
        private ChangeInterface $changeProposals,
        private BallotInterface $ballots,
        private EntityActionDispatcher $entityActionDispatcher,
        private ActivityService $activityService,
        #[Target('cmsContent')]
        private HtmlSanitizerInterface $cmsContent,
    ) {}

    public function findEvent(int $id): ?Event
    {
        return $this->repo->find($id);
    }

    public function findOneForDetails(int $id): ?Event
    {
        return $this->repo->findOneForDetails($id);
    }

    /**
     * @param array<int>|null $restrictToEventIds
     * @return array{items: list<Event>, total: int}
     */
    public function findPublicUpcoming(
        DateTimeInterface $from,
        ?DateTimeInterface $to,
        int $limit,
        int $offset,
        ?array $restrictToEventIds,
        ?string $translatedIn = null,
    ): array {
        return $this->repo->findPublicUpcoming($from, $to, $limit, $offset, $restrictToEventIds, $translatedIn);
    }

    /**
     * @return array<int, Event>
     */
    public function findSeriesMembers(int $seriesId): array
    {
        return $this->repo->findSeriesMembers([$seriesId]);
    }

    /**
     * @param list<int> $eventIds
     * @return array{items: Event[], total: int}
     */
    public function findUpcomingByIds(array $eventIds, DateTimeInterface $from, int $limit, int $offset, ?string $translatedIn = null): array
    {
        return $this->repo->findUpcomingByIds($eventIds, $from, $limit, $offset, $translatedIn);
    }

    /**
     * @param array<int>|null $restrictToEventIds
     */
    public function countAttendedEvents(User $user, ?array $restrictToEventIds = null): int
    {
        return $this->repo->countAttendedEvents($user, $restrictToEventIds);
    }

    /**
     * @param array<int>|null $restrictToEventIds
     */
    public function countUpcomingRsvpEvents(User $user, ?array $restrictToEventIds = null): int
    {
        return $this->repo->countUpcomingRsvpEvents($user, $restrictToEventIds);
    }

    public function hasEvents(): bool
    {
        return $this->repo->count([]) > 0;
    }

    public function applyTranslation(
        Event $event,
        string $locale,
        ?string $title = null,
        ?string $teaser = null,
        ?string $metaDescription = null,
        ?string $description = null,
    ): EventTranslation {
        $translation = $event->findTranslation($locale);
        if ($translation === null) {
            $translation = new EventTranslation();
            $translation->setLanguage($locale);
            $translation->setTitle('');
            $translation->setDescription('');
            $event->addTranslation($translation);
        }

        $this->writeTexts($translation, $title, $teaser, $metaDescription, $description);
        $this->em->persist($translation);

        return $translation;
    }

    public function updateTranslation(
        Event $event,
        User $editor,
        string $locale,
        ?string $title = null,
        ?string $teaser = null,
        ?string $metaDescription = null,
        ?string $description = null,
        bool $allFollowing = false,
    ): int {
        $this->applyTranslation($event, $locale, $title, $teaser, $metaDescription, $description);
        $this->em->flush();

        $eventId = (int) $event->getId();
        $this->activityService->log(AdminEventEdited::TYPE, $editor, ['event_id' => $eventId]);
        $this->entityActionDispatcher->dispatch(EntityAction::UpdateEvent, $eventId);

        if (!$allFollowing) {
            return 0;
        }

        return $this->recurringEventService->writeFollowerTranslations($event, $locale, fn(EventTranslation $translation) => $this->writeTexts(
            $translation,
            $title,
            $teaser,
            $metaDescription,
            $description,
        ));
    }

    /**
     * @param array<int>|null $restrictToEventIds
     * @return array<Event>
     */
    public function findAllForAdmin(?array $restrictToEventIds = null): array
    {
        return $this->repo->findAllForAdmin($restrictToEventIds);
    }

    /**
     * @param array<int>|null $restrictToEventIds
     */
    public function getNextEventId(?array $restrictToEventIds = null): ?int
    {
        return $this->repo->getNextEventId($restrictToEventIds);
    }

    /**
     * @param array<int>|null $eventIds
     * @return array<int, int>
     */
    public function getRsvpCounts(?array $eventIds = null): array
    {
        return $this->repo->getRsvpCounts($eventIds);
    }

    /**
     * @param array<int>|null $restrictToEventIds
     * @return array<Event>
     */
    public function getUpcomingEvents(int $number, ?array $restrictToEventIds = null): array
    {
        return $this->repo->getUpcomingEvents($number, $restrictToEventIds);
    }

    /**
     * @param array<int>|null $restrictToEventIds
     * @return array<Event>
     */
    public function getPastEvents(int $number, ?array $restrictToEventIds = null, ?string $translatedIn = null): array
    {
        return $this->repo->getPastEvents($number, $restrictToEventIds, $translatedIn);
    }

    /**
     * @param array<int>|null $restrictToEventIds
     * @return array<Event>
     */
    public function getPastAttendedEvents(User $user, int $number, ?array $restrictToEventIds = null): array
    {
        return $this->repo->getPastAttendedEvents($user, $number, $restrictToEventIds);
    }

    /**
     * @param array<int>|null $restrictToEventIds
     * @return array<Event>
     */
    public function findFeatured(?array $restrictToEventIds = null, ?string $translatedIn = null): array
    {
        return $this->repo->findFeatured($restrictToEventIds, $translatedIn);
    }

    /**
     * @return Event[]
     */
    public function findByHost(Host $host): array
    {
        return $this->repo->findByHost($host);
    }

    /**
     * @return Event[]
     */
    public function findByLocation(Location $location): array
    {
        return $this->repo->findBy(['location' => $location]);
    }

    /**
     * @param array<int>|null $restrictToEventIds Optional event ID filter
     * @param list<int>|null $cityIds only events whose location lies in one of these cities
     */
    public function getFilteredList(
        EventTimeFilter $time,
        EventSortFilter $sort,
        EventType $type,
        EventRsvpFilter $rsvp,
        ?UserInterface $user = null,
        ?array $restrictToEventIds = null,
        ?string $translatedIn = null,
        ?array $cityIds = null,
    ): array {
        $result = $this->repo->findByFilters($time, $sort, $type, $user, $rsvp, $restrictToEventIds, $translatedIn, $cityIds);

        return $this->structureList($result);
    }

    /**
     * @param array<int>|null $restrictToEventIds
     * @param list<int>|null $cityIds
     * @return list<array{event: Event, rsvpCount: int}> upcoming events with a place on the map, soonest first
     */
    public function findForMap(DateTimeInterface $from, ?DateTimeInterface $to, ?array $restrictToEventIds, ?array $cityIds, string $locale, int $limit): array
    {
        return $this->repo->findForMap($from, $to, $restrictToEventIds, $cityIds, $locale, $limit);
    }

    /**
     * @param array<Event> $events
     * @return array<Event>
     */
    public function keepTranslatedIn(array $events, string $locale): array
    {
        return array_values(array_filter($events, static fn(Event $event): bool => $event->findTranslation($locale) !== null));
    }

    public function updateRecurringEvents(Event $event, ?DateTimeInterface $syncFrom = null): int
    {
        return $this->recurringEventService->updateRecurringEvents($event, $syncFrom);
    }

    public function fillUntitledFollowers(Event $event): int
    {
        return $this->recurringEventService->fillUntitledFollowers($event);
    }

    public function planRealignment(Event $anchor, ScheduleChange $change): RealignmentPlan
    {
        return $this->recurringEventService->planRealignment($anchor, $change);
    }

    public function executeRealignment(RealignmentPlan $plan): RealignmentResult
    {
        return $this->recurringEventService->executeRealignment($plan);
    }

    public function cancelEvent(Event $event): void
    {
        if ($event->isCanceled()) {
            return;
        }

        $now = new DateTimeImmutable();
        $noticeSentAt = $event->getCanceledNoticeSentAt();
        $mayNotify = $noticeSentAt === null || $noticeSentAt < $now->modify(self::CANCEL_NOTICE_WINDOW);
        $notify = $mayNotify && $event->getStart() > $now;

        $event->setCanceled(true);
        if ($notify) {
            $event->setCanceledNoticeSentAt($now);
        }
        $this->em->persist($event);
        $this->em->flush();

        if ($notify) {
            foreach ($event->getRsvp() as $user) {
                $this->notificationEventCanceledEmail->send(['user' => $user, 'event' => $event]);
            }
        }
    }

    public function delete(Event $event): void
    {
        $eventId = (int) $event->getId();
        $series = $event->getSeries();

        foreach ($event->getImages() as $image) {
            $image->setEvent(null);
        }
        foreach ($event->getTranslation() as $translation) {
            $this->em->remove($translation);
        }
        $this->em->remove($event);
        $this->em->flush();

        $this->commentService->deleteAllFor(EventTargetProvider::TYPE, $eventId);
        $this->changeProposals->removeForTarget(ChangeTarget::TARGET_TYPE, $eventId);
        $this->ballots->purgeForSubject(new BallotSubject(Purpose::SUBJECT_TYPE, $eventId));
        if ($series !== null && $this->repo->findSeriesMembers([(int) $series->getId()]) === []) {
            $this->em->remove($series);
            $this->em->flush();
        }

        $this->entityActionDispatcher->dispatch(EntityAction::DeleteEvent, $eventId);
    }

    /** @return array{dates: int, notices: int} */
    public function deleteWithNotices(Event $event, bool $allFollowing): array
    {
        $series = $event->getSeries();
        $targets = [$event];
        if ($allFollowing && $series !== null) {
            $targets = [$event, ...$this->laterSeriesMembers($event)];
            $series->setRule(null);
            $series->setRuleSpec(null);
            $this->em->flush();
        }

        $now = new DateTimeImmutable();
        $notices = 0;
        foreach ($targets as $target) {
            foreach ($this->noticeRecipients($target, $now) as $user) {
                $notices += $this->notificationEventCanceledEmail->send(['user' => $user, 'event' => $target]);
            }
            $this->delete($target);
        }

        return ['dates' => count($targets), 'notices' => $notices];
    }

    /** @return array{later: int, laterLocked: int, isFirst: bool, regenerates: bool, notices: int, followingNotices: int} */
    public function deletionOutlook(Event $event): array
    {
        $now = new DateTimeImmutable();
        $notices = count($this->noticeRecipients($event, $now));
        $series = $event->getSeries();
        if ($series === null) {
            return ['later' => 0, 'laterLocked' => 0, 'isFirst' => true, 'regenerates' => false, 'notices' => $notices, 'followingNotices' => $notices];
        }

        $later = $this->laterSeriesMembers($event);
        $laterLocked = 0;
        $followingNotices = $notices;
        foreach ($later as $member) {
            if ($member->getStatus() === EventStatus::Locked) {
                ++$laterLocked;
            }
            $followingNotices += count($this->noticeRecipients($member, $now));
        }

        $members = $this->repo->findSeriesMembers([(int) $series->getId()]);
        $first = reset($members);
        $isFirst = $first === false || $first->getId() === $event->getId();
        $newest = $this->repo->findNewestSeriesMember((int) $series->getId());
        $regenerates = $series->getRule() !== null && $event->getStart() > $now && $newest?->getId() === $event->getId();

        return [
            'later' => count($later),
            'laterLocked' => $laterLocked,
            'isFirst' => $isFirst,
            'regenerates' => $regenerates,
            'notices' => $notices,
            'followingNotices' => $followingNotices,
        ];
    }

    /** @return list<Event> */
    private function laterSeriesMembers(Event $event): array
    {
        $series = $event->getSeries();
        if ($series === null) {
            return [];
        }

        $members = $this->repo->findFollowUpEvents(seriesId: (int) $series->getId(), greaterThan: $event->getStart());

        return array_values(array_filter($members, static fn(Event $member): bool => $member->getId() !== $event->getId()));
    }

    /** @return list<User> */
    private function noticeRecipients(Event $event, DateTimeImmutable $now): array
    {
        if ($event->isCanceled() || $event->getStart() <= $now) {
            return [];
        }

        return array_values($event->getRsvp()->toArray());
    }

    public function uncancelEvent(Event $event): void
    {
        $event->setCanceled(false);
        $this->em->persist($event);
        $this->em->flush();
    }

    /**
     * @return EventItemAssociation[]
     */
    public function getItemAssociations(int $eventId): array
    {
        return $this->itemAssociationService->listForEvent($eventId);
    }

    /**
     * @return list<string>
     */
    public function getRenderedItemCells(int $eventId): array
    {
        $cells = [];
        foreach ($this->itemAssociationService->listForEvent($eventId) as $association) {
            $provider = $this->itemTypeRegistry->providerForIncludingInactive((string) $association->getItemType());
            if ($provider === null) {
                continue;
            }

            $cell = $provider->renderEventCell((int) $association->getItemId(), $association);
            if ($cell !== null) {
                $cells[] = $cell;
            }
        }

        return $cells;
    }

    public function getItemHeadingKey(int $eventId, ?AttachControl $attachControl): string
    {
        $itemTypes = [];
        foreach ($this->itemAssociationService->listForEvent($eventId) as $association) {
            $itemTypes[(string) $association->getItemType()] = true;
        }

        if ($itemTypes === [] && $attachControl !== null) {
            foreach ($attachControl->getTypes() as $type) {
                $itemTypes[$type->getKey()] = true;
            }
        }

        if (count($itemTypes) !== 1) {
            return self::GENERIC_ITEM_HEADING_KEY;
        }

        $provider = $this->itemTypeRegistry->providerForIncludingInactive((string) array_key_first($itemTypes));

        return $provider?->getEventHeadingKey() ?? self::GENERIC_ITEM_HEADING_KEY;
    }

    public function getPluginImageBox(int $id): ?string
    {
        $enabledPlugins = $this->pluginService->getActiveList();
        foreach ($this->imageBoxProviders as $provider) {
            if (!in_array($provider->getPluginKey(), $enabledPlugins, true)) {
                continue;
            }

            $box = $provider->renderImageBox($id);
            if ($box !== null) {
                return $box;
            }
        }

        return null;
    }

    public function getPluginEventTiles(int $id, EventTileLocation $location): array
    {
        $enabledPlugins = $this->pluginService->getActiveList();
        $tiles = [];
        foreach ($this->plugins as $plugin) {
            if (!in_array($plugin->getPluginKey(), $enabledPlugins, true)) {
                continue;
            }
            $tile = $plugin->getEventTile($id, $location);
            if ($tile !== null) {
                $tiles[] = $tile;
            }
        }

        return $tiles;
    }

    /**
     * @param array<Event> $events
     */
    private function structureList(array $events): array
    {
        $structuredList = [];
        foreach ($events as $event) {
            $key = $event->getStart()->format('Y-m');
            if (!isset($structuredList[$key])) {
                $structuredList[$key] = [
                    'start' => $event->getStart(),
                    'events' => [],
                ];
            }
            $structuredList[$key]['events'][] = $event;
        }

        return $structuredList;
    }

    private function writeTexts(EventTranslation $translation, ?string $title, ?string $teaser, ?string $metaDescription, ?string $description): void
    {
        if ($title !== null) {
            $translation->setTitle($title);
        }
        if ($teaser !== null) {
            $translation->setTeaser($teaser);
        }
        if ($metaDescription !== null) {
            $trimmed = trim($metaDescription);
            $translation->setMetaDescription($trimmed === '' ? null : $trimmed);
        }
        if ($description !== null) {
            $translation->setDescription($this->cmsContent->sanitize($description));
        }
    }
}
