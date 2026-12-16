<?php declare(strict_types=1);

namespace App\Repository;

use App\Entity\Event;
use App\Entity\EventTranslation;
use App\Entity\Host;
use App\Entity\User;
use App\Enum\EventRsvpFilter;
use App\Enum\EventSortFilter;
use App\Enum\EventStatus;
use App\Enum\EventTimeFilter;
use App\Enum\EventType;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Contracts\Service\ResetInterface;

/** @extends ServiceEntityRepository<Event> */
class EventRepository extends ServiceEntityRepository implements ResetInterface
{
    private const int IN_PROGRESS_GRACE_HOURS = 4;

    private array $eventNameLists = [];

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Event::class);
    }

    private function restrictToTranslated(QueryBuilder $qb, string $language): void
    {
        $translated = $this
            ->getEntityManager()
            ->createQueryBuilder()
            ->select('1')
            ->from(EventTranslation::class, 'tl')
            ->where('tl.event = e')
            ->andWhere('tl.language = :translatedIn');

        $qb->andWhere($qb->expr()->exists($translated->getDQL()))->setParameter('translatedIn', $language);
    }

    /**
     * @param array<int>|null $restrictToEventIds Optional event ID filter
     * @param list<int>|null $cityIds only events whose location lies in one of these cities
     * @return Event[]
     */
    public function findByFilters(
        EventTimeFilter $time,
        EventSortFilter $sort,
        EventType $type,
        ?UserInterface $user = null,
        ?EventRsvpFilter $rsvp = null,
        ?array $restrictToEventIds = null,
        ?string $translatedIn = null,
        ?array $cityIds = null,
    ): array {
        if ($cityIds === []) {
            return [];
        }

        $qb = $this
            ->createQueryBuilder('e')
            ->leftJoin('e.translations', 't')
            ->addSelect('t')
            ->leftJoin('e.rsvp', 'r')
            ->addSelect('r')
            ->leftJoin('e.previewImage', 'pi')
            ->addSelect('pi')
            ->andWhere('e.status IN (:statuses)')
            ->setParameter('statuses', EventStatus::visibleValues());

        $cutoff = $this->inProgressCutoff();
        match ($time) {
            EventTimeFilter::Past => $qb->andWhere('COALESCE(e.stop, e.start) < :cutoff')->setParameter('cutoff', $cutoff),
            EventTimeFilter::Future => $qb->andWhere('COALESCE(e.stop, e.start) >= :cutoff')->setParameter('cutoff', $cutoff),
            EventTimeFilter::All => null,
        };

        if ($type !== EventType::All) {
            $qb->andWhere('e.type = :type')->setParameter('type', $type->value);
        }

        if ($rsvp instanceof EventRsvpFilter && $rsvp !== EventRsvpFilter::All && $user instanceof User) {
            if ($rsvp === EventRsvpFilter::My) {
                $qb->innerJoin('e.rsvp', 'u', 'WITH', 'u.id = :userId')->setParameter('userId', $user->getId());
            }
        }

        if ($restrictToEventIds !== null) {
            if ($restrictToEventIds === []) {
                return [];
            }
            $qb->andWhere('e.id IN (:eventIds)')->setParameter('eventIds', $restrictToEventIds);
        }

        if ($translatedIn !== null) {
            $this->restrictToTranslated($qb, $translatedIn);
        }

        if ($cityIds !== null) {
            $qb->innerJoin('e.location', 'cityLocation')->andWhere('cityLocation.cityId IN (:cityIds)')->setParameter('cityIds', $cityIds);
        }

        $qb->orderBy('e.start', $sort === EventSortFilter::NewToOld ? SortDirection::Descending : SortDirection::Ascending);

        return $qb->getQuery()->getResult();
    }

    /**
     * @return array<int, list<string>> event id => languages it has text in
     */
    public function findUpcomingTranslationLanguages(): array
    {
        $rows = $this
            ->createQueryBuilder('e')
            ->select('e.id AS id', 't.language AS language')
            ->innerJoin('e.translations', 't')
            ->andWhere('e.status IN (:statuses)')
            ->andWhere('COALESCE(e.stop, e.start) >= :cutoff')
            ->setParameter('statuses', EventStatus::visibleValues())
            ->setParameter('cutoff', $this->inProgressCutoff())
            ->getQuery()
            ->getArrayResult();

        $languagesByEventId = [];
        foreach ($rows as $row) {
            $languagesByEventId[(int) $row['id']][] = (string) $row['language'];
        }

        return $languagesByEventId;
    }

    private function inProgressCutoff(): DateTimeImmutable
    {
        return new DateTimeImmutable()->modify('-' . self::IN_PROGRESS_GRACE_HOURS . ' hours');
    }

    /**
     * @param array<int>|null $restrictToEventIds Optional event ID filter
     * @return array<Event>
     */
    public function findUpcomingEventsWithinRange(DateTimeInterface $start, DateTimeInterface $end, ?array $restrictToEventIds = null): array
    {
        $qb = $this
            ->createQueryBuilder('e')
            ->leftJoin('e.translations', 't')
            ->addSelect('t')
            ->where('e.start BETWEEN :start AND :end')
            ->andWhere('e.status IN (:statuses)')
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->setParameter('statuses', EventStatus::visibleValues());

        if ($restrictToEventIds !== null) {
            if ($restrictToEventIds === []) {
                return [];
            }
            $qb->andWhere('e.id IN (:eventIds)')->setParameter('eventIds', $restrictToEventIds);
        }

        return $qb->orderBy('e.start', SortDirection::Ascending)->getQuery()->getResult();
    }

    public function claimAnnouncement(Event $event, DateTimeImmutable $now): bool
    {
        $claimed = $this
            ->createQueryBuilder('e')
            ->update()
            ->set('e.announcementSentAt', ':now')
            ->where('e.id = :id')
            ->andWhere('e.announcementSentAt IS NULL')
            ->setParameter('now', $now)
            ->setParameter('id', $event->getId())
            ->getQuery()
            ->execute();

        if ($claimed !== 1) {
            return false;
        }

        $event->setAnnouncementSentAt($now);

        return true;
    }

    /**
     * @return array<Event>
     */
    public function findUpcomingEventsNeedingRsvpNotification(DateTimeInterface $from, DateTimeInterface $to): array
    {
        return $this
            ->createQueryBuilder('e')
            ->innerJoin('e.rsvp', 'r')
            ->where('e.start BETWEEN :from AND :to')
            ->andWhere('e.rsvpNotificationSentAt IS NULL')
            ->andWhere('e.canceled = :notCanceled')
            ->andWhere('e.status IN (:statuses)')
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->setParameter('notCanceled', false)
            ->setParameter('statuses', EventStatus::visibleValues())
            ->groupBy('e.id')
            ->orderBy('e.start', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return array<Event>
     */
    public function findEventsNeedingReminder(DateTimeInterface $from, DateTimeInterface $to): array
    {
        return $this
            ->createQueryBuilder('e')
            ->innerJoin('e.rsvp', 'r')
            ->leftJoin('e.translations', 't')
            ->addSelect('t')
            ->where('e.start BETWEEN :from AND :to')
            ->andWhere('e.eventReminderSentAt IS NULL')
            ->andWhere('e.canceled = :notCanceled')
            ->andWhere('e.status IN (:statuses)')
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->setParameter('notCanceled', false)
            ->setParameter('statuses', EventStatus::visibleValues())
            ->groupBy('e.id')
            ->addGroupBy('t.id')
            ->orderBy('e.start', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return array<Event>
     */
    public function findUpcomingEventsNotRsvpdByUser(DateTimeInterface $from, DateTimeInterface $to, User $user): array
    {
        return $this
            ->createQueryBuilder('e')
            ->leftJoin('e.translations', 't')
            ->addSelect('t')
            ->leftJoin('e.location', 'l')
            ->addSelect('l')
            ->where('e.start BETWEEN :from AND :to')
            ->andWhere('e.canceled = :notCanceled')
            ->andWhere('e.status IN (:statuses)')
            ->andWhere(':user NOT MEMBER OF e.rsvp')
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->setParameter('notCanceled', false)
            ->setParameter('statuses', EventStatus::visibleValues())
            ->setParameter('user', $user)
            ->orderBy('e.start', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return array<Event>
     */
    public function findUpcomingEventsWithRsvp(DateTimeInterface $from, DateTimeInterface $to): array
    {
        return $this
            ->createQueryBuilder('e')
            ->leftJoin('e.rsvp', 'r')
            ->addSelect('r')
            ->where('e.start BETWEEN :from AND :to')
            ->andWhere('e.canceled = :notCanceled')
            ->andWhere('e.status IN (:statuses)')
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->setParameter('notCanceled', false)
            ->setParameter('statuses', EventStatus::visibleValues())
            ->orderBy('e.start', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    public function getEventNameList(string $language): array
    {
        if (isset($this->eventNameLists[$language])) {
            return $this->eventNameLists[$language];
        }

        $rows = $this
            ->getEntityManager()
            ->createQuery(sprintf(
                'SELECT e.id, (SELECT t.title FROM %s t WHERE t.event = e AND t.language = :language) AS title FROM %s e',
                EventTranslation::class,
                Event::class,
            ))
            ->setParameter('language', $language)
            ->getArrayResult();

        $list = [];
        foreach ($rows as $row) {
            $list[(int) $row['id']] = $row['title'] ?? '';
        }

        return $this->eventNameLists[$language] = $list;
    }

    /**
     * @param array<int>|null $restrictToEventIds Optional event ID filter
     * @return array<Event>
     */
    public function getUpcomingEvents(int $number = 3, ?array $restrictToEventIds = null): array
    {
        // Two-step query so setMaxResults applies to distinct events, not to the
        // post-join row count. Fetch-joining translations + rsvp inflates the row
        // count per event; a single-pass LIMIT would truncate inside one event
        // and hydrate fewer distinct entities than requested.
        if ($restrictToEventIds === []) {
            return [];
        }

        $idsQb = $this
            ->createQueryBuilder('e')
            ->select('e.id')
            ->where('e.start > :date')
            ->setParameter('date', new DateTimeImmutable())
            ->andWhere('e.status IN (:statuses)')
            ->setParameter('statuses', EventStatus::visibleValues())
            ->orderBy('e.start', SortDirection::Ascending)
            ->setMaxResults($number);

        if ($restrictToEventIds !== null) {
            $idsQb->andWhere('e.id IN (:eventIds)')->setParameter('eventIds', $restrictToEventIds);
        }

        $ids = $idsQb->getQuery()->getSingleColumnResult();
        if ($ids === []) {
            return [];
        }

        return $this
            ->createQueryBuilder('e')
            ->leftJoin('e.translations', 't')
            ->addSelect('t')
            ->leftJoin('e.location', 'l')
            ->addSelect('l')
            ->leftJoin('e.rsvp', 'r')
            ->addSelect('r')
            ->leftJoin('e.previewImage', 'pi')
            ->addSelect('pi')
            ->where('e.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->orderBy('e.start', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * @param array<int>|null $restrictToEventIds Optional event ID filter
     * @return array<Event>
     */
    public function getPastEvents(int $number = 3, ?array $restrictToEventIds = null, ?string $translatedIn = null): array
    {
        // Two-step query so setMaxResults applies to distinct events, not to the
        // post-join row count. Fetch-joining translations + rsvp inflates the row
        // count per event; a single-pass LIMIT would truncate inside one event
        // and hydrate fewer distinct entities than requested.
        if ($restrictToEventIds === []) {
            return [];
        }

        $idsQb = $this
            ->createQueryBuilder('e')
            ->select('e.id')
            ->where('e.start < :date')
            ->setParameter('date', new DateTimeImmutable())
            ->andWhere('e.status IN (:statuses)')
            ->setParameter('statuses', EventStatus::visibleValues())
            ->orderBy('e.start', SortDirection::Descending)
            ->setMaxResults($number);

        if ($restrictToEventIds !== null) {
            $idsQb->andWhere('e.id IN (:eventIds)')->setParameter('eventIds', $restrictToEventIds);
        }

        if ($translatedIn !== null) {
            $this->restrictToTranslated($idsQb, $translatedIn);
        }

        $ids = $idsQb->getQuery()->getSingleColumnResult();
        if ($ids === []) {
            return [];
        }

        return $this
            ->createQueryBuilder('e')
            ->leftJoin('e.translations', 't')
            ->addSelect('t')
            ->leftJoin('e.location', 'l')
            ->addSelect('l')
            ->leftJoin('e.rsvp', 'r')
            ->addSelect('r')
            ->leftJoin('e.previewImage', 'pi')
            ->addSelect('pi')
            ->where('e.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->orderBy('e.start', SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }

    /**
     * @param array<int>|null $restrictToEventIds Optional event ID filter
     * @return array<Event>
     */
    public function getPastAttendedEvents(User $user, int $number = 20, ?array $restrictToEventIds = null): array
    {
        $qb = $this
            ->createQueryBuilder('e')
            ->leftJoin('e.translations', 't')
            ->addSelect('t')
            ->leftJoin('e.location', 'l')
            ->addSelect('l')
            ->leftJoin('e.rsvp', 'r')
            ->addSelect('r')
            ->leftJoin('e.previewImage', 'pi')
            ->addSelect('pi')
            ->where('e.start < :date')
            ->andWhere(':user MEMBER OF e.rsvp')
            ->setParameter('date', new DateTimeImmutable())
            ->setParameter('user', $user)
            ->andWhere('e.status IN (:statuses)')
            ->setParameter('statuses', EventStatus::visibleValues());

        if ($restrictToEventIds !== null) {
            if ($restrictToEventIds === []) {
                return [];
            }
            $qb->andWhere('e.id IN (:eventIds)')->setParameter('eventIds', $restrictToEventIds);
        }

        return $qb->orderBy('e.start', SortDirection::Descending)->setMaxResults($number)->getQuery()->getResult();
    }

    /**
     * @param array<int>|null $restrictToEventIds Optional event ID filter
     */
    public function countAttendedEvents(User $user, ?array $restrictToEventIds = null): int
    {
        if ($restrictToEventIds === []) {
            return 0;
        }

        $qb = $this
            ->createQueryBuilder('e')
            ->select('COUNT(e.id)')
            ->where('e.start < :date')
            ->andWhere(':user MEMBER OF e.rsvp')
            ->setParameter('date', new DateTimeImmutable())
            ->setParameter('user', $user)
            ->andWhere('e.status IN (:statuses)')
            ->setParameter('statuses', EventStatus::visibleValues());

        if ($restrictToEventIds !== null) {
            $qb->andWhere('e.id IN (:eventIds)')->setParameter('eventIds', $restrictToEventIds);
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * @param array<int>|null $restrictToEventIds Optional event ID filter
     */
    public function countUpcomingRsvpEvents(User $user, ?array $restrictToEventIds = null): int
    {
        if ($restrictToEventIds === []) {
            return 0;
        }

        $qb = $this
            ->createQueryBuilder('e')
            ->select('COUNT(e.id)')
            ->where('e.start >= :date')
            ->andWhere(':user MEMBER OF e.rsvp')
            ->setParameter('date', new DateTimeImmutable())
            ->setParameter('user', $user)
            ->andWhere('e.status IN (:statuses)')
            ->setParameter('statuses', EventStatus::visibleValues());

        if ($restrictToEventIds !== null) {
            $qb->andWhere('e.id IN (:eventIds)')->setParameter('eventIds', $restrictToEventIds);
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * @return array<int, Event>
     */
    public function findFollowUpEvents(int $seriesId, DateTimeInterface $greaterThan): array
    {
        $qb = $this->getEntityManager()->createQueryBuilder();
        $query = $qb
            ->select('e')
            ->from(Event::class, 'e')
            ->where('e.series = :seriesId')
            ->andWhere('e.start > :greaterThan')
            ->setParameter('seriesId', $seriesId)
            ->setParameter('greaterThan', $greaterThan)
            ->orderBy('e.start', SortDirection::Ascending)
            ->getQuery();

        return $query->getResult();
    }

    /**
     * @param array<int> $seriesIds
     * @return array<int, Event>
     */
    public function findSeriesMembers(array $seriesIds): array
    {
        if ($seriesIds === []) {
            return [];
        }

        return $this
            ->createQueryBuilder('e')
            ->leftJoin('e.translations', 't')
            ->addSelect('t')
            ->where('e.series IN (:seriesIds)')
            ->setParameter('seriesIds', $seriesIds)
            ->orderBy('e.start', SortDirection::Ascending)
            ->addOrderBy('e.id', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    public function findNewestSeriesMember(int $seriesId): ?Event
    {
        return $this
            ->createQueryBuilder('e')
            ->where('e.series = :seriesId')
            ->andWhere('e.status != :locked')
            ->setParameter('seriesId', $seriesId)
            ->setParameter('locked', EventStatus::Locked->value)
            ->orderBy('e.start', SortDirection::Descending)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @param array<int>|null $restrictToEventIds Optional event ID filter
     */
    public function getNextEventId(?array $restrictToEventIds = null): ?int
    {
        $now = new DateTimeImmutable();
        foreach ($this->findAllForAdmin($restrictToEventIds) as $event) {
            if (!$event->isOverAt($now)) {
                return $event->getId();
            }
        }

        return null;
    }

    /**
     * @param  array<int>|null    $restrictToEventIds
     * @return array<string, int> "YYYY-MM-DD - title" => event id, most recent first
     */
    public function getOccurrenceChoices(
        string $locale,
        ?array $restrictToEventIds,
        int $limit,
        ?DateTimeImmutable $startsFrom = null,
        ?DateTimeImmutable $startsUntil = null,
    ): array {
        if ($restrictToEventIds === []) {
            return [];
        }

        $idsQb = $this
            ->createQueryBuilder('e')
            ->select('e.id')
            ->andWhere('e.status IN (:statuses)')
            ->setParameter('statuses', EventStatus::visibleValues())
            ->orderBy('e.start', SortDirection::Descending)
            ->setMaxResults($limit);

        if ($restrictToEventIds !== null) {
            $idsQb->andWhere('e.id IN (:eventIds)')->setParameter('eventIds', $restrictToEventIds);
        }
        if ($startsFrom !== null) {
            $idsQb->andWhere('e.start >= :startsFrom')->setParameter('startsFrom', $startsFrom);
        }
        if ($startsUntil !== null) {
            $idsQb->andWhere('e.start <= :startsUntil')->setParameter('startsUntil', $startsUntil);
        }

        $ids = $idsQb->getQuery()->getSingleColumnResult();
        if ($ids === []) {
            return [];
        }

        $events = $this
            ->createQueryBuilder('e')
            ->leftJoin('e.translations', 't')
            ->addSelect('t')
            ->where('e.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->orderBy('e.start', SortDirection::Descending)
            ->getQuery()
            ->getResult();

        $choices = [];
        foreach ($events as $event) {
            $label = sprintf('%s - %s', (string) $event->getStart()?->format('Y-m-d'), $event->getTitle($locale));
            $choices[$label] = (int) $event->getId();
        }

        return $choices;
    }

    public function getChoices(string $locale): array
    {
        $events = $this
            ->createQueryBuilder('e')
            ->leftJoin('e.translations', 't')
            ->addSelect('t')
            ->where('e.initial = :initial')
            ->setParameter('initial', true)
            ->getQuery()
            ->getResult();

        /** @var list<Event> $events */
        $list = [];
        foreach ($events as $event) {
            $list[$event->getTitle($locale)] = $event->getId();
        }

        return $list;
    }

    /**
     * @param array<int>|null $restrictToEventIds Optional event ID filter
     * @return array<Event>
     */
    public function getPastEventsWithoutPhotos(int $limit = 5, ?array $restrictToEventIds = null): array
    {
        if ($restrictToEventIds === []) {
            return [];
        }

        $qb = $this
            ->createQueryBuilder('e')
            ->leftJoin('e.translations', 't')
            ->addSelect('t')
            ->leftJoin('e.images', 'i')
            ->where('e.start < :date')
            ->andWhere('i.id IS NULL')
            ->setParameter('date', new DateTimeImmutable());

        if ($restrictToEventIds !== null) {
            $qb->andWhere('e.id IN (:eventIds)')->setParameter('eventIds', $restrictToEventIds);
        }

        return $qb->orderBy('e.start', SortDirection::Descending)->setMaxResults($limit)->getQuery()->getResult();
    }

    /**
     * @param array<int>|null $restrictToEventIds Optional event ID filter
     */
    public function getSeriesCount(?array $restrictToEventIds = null): int
    {
        if ($restrictToEventIds === []) {
            return 0;
        }

        $qb = $this->createQueryBuilder('e')->select('COUNT(DISTINCT e.series)')->where('e.series IS NOT NULL');

        if ($restrictToEventIds !== null) {
            $qb->andWhere('e.id IN (:eventIds)')->setParameter('eventIds', $restrictToEventIds);
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * @param array<int>|null $restrictToEventIds
     * @return array<Event>
     */
    public function findUpcomingWithLowRsvp(int $daysAhead = 14, int $minYes = 3, ?array $restrictToEventIds = null): array
    {
        if ($restrictToEventIds === []) {
            return [];
        }

        $now = new DateTimeImmutable();
        $until = new DateTimeImmutable()->modify(sprintf('+%d days', $daysAhead));

        $qb = $this
            ->createQueryBuilder('e')
            ->leftJoin('e.translations', 't')
            ->addSelect('t')
            ->leftJoin('e.rsvp', 'r')
            ->where('e.start BETWEEN :now AND :until')
            ->setParameter('now', $now)
            ->setParameter('until', $until)
            ->groupBy('e.id')
            ->having('COUNT(r.id) < :minYes')
            ->setParameter('minYes', $minYes)
            ->orderBy('e.start', SortDirection::Ascending);

        if ($restrictToEventIds !== null) {
            $qb->andWhere('e.id IN (:eventIds)')->setParameter('eventIds', $restrictToEventIds);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * @param array<int>|null $restrictToEventIds Optional event ID filter
     * @return array<Event>
     */
    public function findAllForAdmin(?array $restrictToEventIds = null): array
    {
        $qb = $this
            ->createQueryBuilder('e')
            ->leftJoin('e.translations', 't')
            ->addSelect('t')
            ->leftJoin('e.location', 'l')
            ->addSelect('l')
            ->leftJoin('e.series', 's')
            ->addSelect('s');

        if ($restrictToEventIds !== null) {
            if ($restrictToEventIds === []) {
                return [];
            }
            $qb->andWhere('e.id IN (:eventIds)')->setParameter('eventIds', $restrictToEventIds);
        }

        return $qb->orderBy('e.start', SortDirection::Ascending)->getQuery()->getResult();
    }

    /**
     * @param array<int>|null $eventIds Optional event ID filter
     * @return array<int, int> Map of event ID to RSVP count
     */
    public function getRsvpCounts(?array $eventIds = null): array
    {
        $qb = $this
            ->getEntityManager()
            ->createQueryBuilder()
            ->select('e.id', 'COUNT(r.id) as cnt')
            ->from(Event::class, 'e')
            ->leftJoin('e.rsvp', 'r')
            ->groupBy('e.id');

        if ($eventIds !== null && $eventIds !== []) {
            $qb->andWhere('e.id IN (:ids)')->setParameter('ids', $eventIds);
        }

        return array_column($qb->getQuery()->getArrayResult(), 'cnt', 'id');
    }

    /**
     * @param array<int>|null $restrictToEventIds Optional event ID filter
     * @return array<Event>
     */
    public function findFeatured(?array $restrictToEventIds = null, ?string $translatedIn = null): array
    {
        if ($restrictToEventIds === []) {
            return [];
        }

        $qb = $this
            ->createQueryBuilder('e')
            ->leftJoin('e.translations', 't')
            ->addSelect('t')
            ->leftJoin('e.location', 'l')
            ->addSelect('l')
            ->leftJoin('e.previewImage', 'pi')
            ->addSelect('pi')
            ->where('e.featured = :featured')
            ->setParameter('featured', true)
            ->andWhere('e.status IN (:statuses)')
            ->setParameter('statuses', EventStatus::visibleValues())
            ->orderBy('e.start', SortDirection::Descending);

        if ($restrictToEventIds !== null) {
            $qb->andWhere('e.id IN (:ids)')->setParameter('ids', $restrictToEventIds);
        }

        if ($translatedIn !== null) {
            $this->restrictToTranslated($qb, $translatedIn);
        }

        return $qb->getQuery()->getResult();
    }

    /** @return list<int> */
    public function findIdsByLocation(int $locationId): array
    {
        $rows = $this
            ->createQueryBuilder('e')
            ->select('e.id')
            ->where('e.location = :location')
            ->setParameter('location', $locationId)
            ->getQuery()
            ->getSingleColumnResult();

        return array_map(intval(...), $rows);
    }

    public function findOneForDetails(int $id): ?Event
    {
        return $this
            ->createQueryBuilder('e')
            ->leftJoin('e.translations', 't')
            ->addSelect('t')
            ->leftJoin('e.location', 'l')
            ->addSelect('l')
            ->leftJoin('e.previewImage', 'pi')
            ->addSelect('pi')
            ->leftJoin('e.images', 'img')
            ->addSelect('img')
            ->leftJoin('e.host', 'h')
            ->addSelect('h')
            ->leftJoin('h.user', 'hu')
            ->addSelect('hu')
            ->leftJoin('e.rsvp', 'r')
            ->addSelect('r')
            ->leftJoin('r.image', 'ri')
            ->addSelect('ri')
            ->where('e.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @param array<int> $eventIds
     * @return array<Event>
     */
    public function findByIds(array $eventIds, string $orderBy = 'start', SortDirection $direction = SortDirection::Descending): array
    {
        if ($eventIds === []) {
            return [];
        }

        return $this
            ->createQueryBuilder('e')
            ->leftJoin('e.translations', 't')
            ->addSelect('t')
            ->where('e.id IN (:eventIds)')
            ->setParameter('eventIds', $eventIds)
            ->orderBy('e.' . $orderBy, $direction)
            ->getQuery()
            ->getResult();
    }

    /**
     * @param array<int>|null $restrictToEventIds null = no restriction, [] = empty result
     * @return array{items: Event[], total: int}
     */
    /**
     * @param list<int> $eventIds
     * @return array{items: Event[], total: int}
     */
    public function findUpcomingByIds(array $eventIds, DateTimeInterface $from, int $limit, int $offset, ?string $translatedIn = null): array
    {
        if ($eventIds === []) {
            return ['items' => [], 'total' => 0];
        }

        $qb = $this
            ->createQueryBuilder('e')
            ->where('e.start >= :from')
            ->andWhere('e.status IN (:statuses)')
            ->andWhere('e.id IN (:eventIds)')
            ->setParameter('from', $from)
            ->setParameter('statuses', EventStatus::visibleValues())
            ->setParameter('eventIds', $eventIds);

        if ($translatedIn !== null) {
            $this->restrictToTranslated($qb, $translatedIn);
        }

        $countQb = clone $qb;
        $total = (int) $countQb->select('COUNT(DISTINCT e.id)')->getQuery()->getSingleScalarResult();

        $ids = $qb
            ->select('e.id')
            ->orderBy('e.start', SortDirection::Ascending)
            ->addOrderBy('e.id', SortDirection::Ascending)
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getSingleColumnResult();

        if ($ids === []) {
            return ['items' => [], 'total' => $total];
        }

        $events = $this
            ->createQueryBuilder('e')
            ->leftJoin('e.translations', 't')
            ->addSelect('t')
            ->where('e.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getResult();

        /** @var list<Event> $events */
        $byId = [];
        foreach ($events as $event) {
            $byId[$event->getId()] = $event;
        }
        $items = [];
        foreach ($ids as $id) {
            if (!isset($byId[(int) $id])) {
                continue;
            }

            $items[] = $byId[(int) $id];
        }

        return ['items' => $items, 'total' => $total];
    }

    public function findPublicUpcoming(
        DateTimeInterface $from,
        ?DateTimeInterface $to,
        int $limit,
        int $offset,
        ?array $restrictToEventIds,
        ?string $translatedIn = null,
    ): array {
        if ($restrictToEventIds === []) {
            return ['items' => [], 'total' => 0];
        }

        $qb = $this
            ->createQueryBuilder('e')
            ->where('e.start >= :from')
            ->andWhere('e.canceled = :notCanceled')
            ->andWhere('e.status IN (:statuses)')
            ->setParameter('from', $from)
            ->setParameter('notCanceled', false)
            ->setParameter('statuses', EventStatus::visibleValues());

        if ($to !== null) {
            $qb->andWhere('e.start <= :to')->setParameter('to', $to);
        }

        if ($restrictToEventIds !== null) {
            $qb->andWhere('e.id IN (:eventIds)')->setParameter('eventIds', $restrictToEventIds);
        }

        if ($translatedIn !== null) {
            $this->restrictToTranslated($qb, $translatedIn);
        }

        $countQb = clone $qb;
        $total = (int) $countQb->select('COUNT(DISTINCT e.id)')->getQuery()->getSingleScalarResult();

        $ids = $qb
            ->select('e.id')
            ->orderBy('e.start', SortDirection::Ascending)
            ->addOrderBy('e.id', SortDirection::Ascending)
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getSingleColumnResult();

        if ($ids === []) {
            return ['items' => [], 'total' => $total];
        }

        $events = $this
            ->createQueryBuilder('e')
            ->leftJoin('e.translations', 't')
            ->addSelect('t')
            ->where('e.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getResult();

        /** @var list<Event> $events */
        $byId = [];
        foreach ($events as $event) {
            $byId[$event->getId()] = $event;
        }
        $items = [];
        foreach ($ids as $id) {
            if (!isset($byId[(int) $id])) {
                continue;
            }

            $items[] = $byId[(int) $id];
        }

        return ['items' => $items, 'total' => $total];
    }

    /**
     * @param array<int>|null $restrictToEventIds
     * @return Event[]
     */
    public function findForCalendarFeed(DateTimeInterface $from, DateTimeInterface $until, int $limit, ?array $restrictToEventIds = null): array
    {
        if ($restrictToEventIds === []) {
            return [];
        }

        $query = $this
            ->createQueryBuilder('e')
            ->select('e.id')
            ->where('e.status IN (:statuses)')
            ->andWhere('COALESCE(e.stop, e.start) >= :from')
            ->andWhere('e.start <= :until')
            ->setParameter('statuses', EventStatus::visibleValues())
            ->setParameter('from', $from)
            ->setParameter('until', $until)
            ->orderBy('e.start', SortDirection::Ascending)
            ->setMaxResults($limit);
        if ($restrictToEventIds !== null) {
            $query->andWhere('e.id IN (:allowed)')->setParameter('allowed', $restrictToEventIds);
        }

        $ids = $query->getQuery()->getSingleColumnResult();

        if ($ids === []) {
            return [];
        }

        return $this
            ->createQueryBuilder('e')
            ->leftJoin('e.translations', 't')
            ->addSelect('t')
            ->leftJoin('e.location', 'l')
            ->addSelect('l')
            ->where('e.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->orderBy('e.start', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    public function findForSitemap(): array
    {
        return $this
            ->createQueryBuilder('e')
            ->where('e.status IN (:statuses)')
            ->andWhere('e.canceled = :notCanceled')
            ->setParameter('statuses', EventStatus::visibleValues())
            ->setParameter('notCanceled', false)
            ->orderBy('e.start', SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return Event[]
     */
    public function findByHost(Host $host): array
    {
        return $this
            ->createQueryBuilder('e')
            ->join('e.host', 'h')
            ->where('h = :host')
            ->setParameter('host', $host)
            ->getQuery()
            ->getResult();
    }

    public function reset(): void
    {
        $this->eventNameLists = [];
    }

    /**
     * @param array<int>|null $restrictToEventIds
     * @param list<int>|null $cityIds
     * @return list<array{event: Event, rsvpCount: int}> soonest first
     */
    public function findForMap(
        DateTimeInterface $from,
        ?DateTimeInterface $to,
        ?array $restrictToEventIds,
        ?array $cityIds,
        string $translatedIn,
        int $limit,
    ): array {
        if ($restrictToEventIds === [] || $cityIds === []) {
            return [];
        }

        $qb = $this
            ->createQueryBuilder('e')
            ->select('e.id AS id', 'SIZE(e.rsvp) AS rsvpCount')
            ->innerJoin('e.location', 'l')
            ->where('e.status IN (:statuses)')
            ->andWhere("l.latitude IS NOT NULL AND l.latitude != '' AND l.longitude IS NOT NULL AND l.longitude != ''")
            ->andWhere('ABS(l.latitude) + ABS(l.longitude) > 0')
            ->andWhere('COALESCE(e.stop, e.start) >= :from')
            ->setParameter('statuses', EventStatus::visibleValues())
            ->setParameter('from', $from)
            ->orderBy('e.start', SortDirection::Ascending)
            ->addOrderBy('e.id', SortDirection::Ascending)
            ->setMaxResults($limit);

        if ($to !== null) {
            $qb->andWhere('e.start <= :to')->setParameter('to', $to);
        }
        if ($restrictToEventIds !== null) {
            $qb->andWhere('e.id IN (:eventIds)')->setParameter('eventIds', $restrictToEventIds);
        }
        if ($cityIds !== null) {
            $qb->andWhere('l.cityId IN (:cityIds)')->setParameter('cityIds', $cityIds);
        }
        $this->restrictToTranslated($qb, $translatedIn);

        $counts = [];
        foreach ($qb->getQuery()->getArrayResult() as $row) {
            $counts[(int) $row['id']] = (int) $row['rsvpCount'];
        }
        if ($counts === []) {
            return [];
        }

        $events = $this
            ->createQueryBuilder('e')
            ->addSelect('l', 't')
            ->innerJoin('e.location', 'l')
            ->leftJoin('e.translations', 't')
            ->where('e.id IN (:ids)')
            ->setParameter('ids', array_keys($counts))
            ->getQuery()
            ->getResult();
        $byId = [];
        foreach ($events as $event) {
            $byId[(int) $event->getId()] = $event;
        }

        $found = [];
        foreach ($counts as $id => $rsvpCount) {
            if (isset($byId[$id])) {
                $found[] = ['event' => $byId[$id], 'rsvpCount' => $rsvpCount];
            }
        }

        return $found;
    }
}
