<?php declare(strict_types=1);

namespace App\Repository;

use App\Activity\Messages\BlockedUser;
use App\Activity\Messages\ChangedUsername;
use App\Activity\Messages\EventImageUploaded;
use App\Activity\Messages\FollowedUser;
use App\Activity\Messages\Login;
use App\Activity\Messages\RsvpNo;
use App\Activity\Messages\RsvpYes;
use App\Activity\Messages\UnblockedUser;
use App\Activity\Messages\UpdatedProfilePicture;
use App\Entity\Activity;
use App\Entity\Event;
use App\Entity\User;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;

/**
 * @extends ServiceEntityRepository<Activity>
 */
class ActivityRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Activity::class);
    }

    /**
     * @param array<string, DateTimeImmutable|null> $sinceByRange
     * @return array{total: int, ranges: array<string, int>}
     */
    public function countByRange(array $sinceByRange, ?int $userId = null, ?string $type = null): array
    {
        $qb = $this->createQueryBuilder('a')->select('COUNT(a.id) AS total');
        $aliases = [];
        foreach (array_keys($sinceByRange) as $index => $range) {
            $conditions = [];
            if ($userId !== null) {
                $conditions[] = 'IDENTITY(a.user) = :user';
            }
            if ($type !== null) {
                $conditions[] = 'a.type = :type';
            }
            if ($sinceByRange[$range] !== null) {
                $conditions[] = 'a.createdAt >= :since' . $index;
                $qb->setParameter('since' . $index, $sinceByRange[$range]);
            }
            $aliases[$range] = 'range' . $index;
            $qb->addSelect(
                $conditions === []
                    ? sprintf('COUNT(a.id) AS %s', $aliases[$range])
                    : sprintf('SUM(CASE WHEN %s THEN 1 ELSE 0 END) AS %s', implode(' AND ', $conditions), $aliases[$range]),
            );
        }
        if ($userId !== null) {
            $qb->setParameter('user', $userId);
        }
        if ($type !== null) {
            $qb->setParameter('type', $type);
        }

        $row = $qb->getQuery()->getSingleResult();
        $ranges = [];
        foreach ($aliases as $range => $alias) {
            $ranges[$range] = (int) $row[$alias];
        }

        return ['total' => (int) $row['total'], 'ranges' => $ranges];
    }

    /**
     * @return array<string, int>
     */
    public function countByActivityType(?DateTimeImmutable $since = null, ?int $userId = null): array
    {
        $qb = $this->createQueryBuilder('a')->select('a.type AS type', 'COUNT(a.id) AS total')->groupBy('a.type')->orderBy('a.type');
        if ($since !== null) {
            $qb->andWhere('a.createdAt >= :since')->setParameter('since', $since);
        }
        if ($userId !== null) {
            $qb->andWhere('a.user = :user')->setParameter('user', $userId);
        }

        $counts = [];
        foreach ($qb->getQuery()->getArrayResult() as $row) {
            $counts[(string) $row['type']] = (int) $row['total'];
        }

        return $counts;
    }

    public function findMostRecent(): ?Activity
    {
        return $this->createQueryBuilder('a')->orderBy('a.createdAt', SortDirection::Descending)->setMaxResults(1)->getQuery()->getOneOrNullResult();
    }

    /**
     * @return Activity[]
     */
    public function findRecentForAdmin(int $limit, int $offset = 0, ?DateTimeImmutable $since = null, ?int $userId = null, ?string $type = null): array
    {
        $qb = $this
            ->createQueryBuilder('a')
            ->leftJoin('a.user', 'u')
            ->addSelect('u')
            ->orderBy('a.createdAt', SortDirection::Descending)
            ->addOrderBy('a.id', SortDirection::Descending)
            ->setFirstResult($offset)
            ->setMaxResults($limit);

        if ($since !== null) {
            $qb->andWhere('a.createdAt >= :since')->setParameter('since', $since);
        }
        if ($userId !== null) {
            $qb->andWhere('a.user = :user')->setParameter('user', $userId);
        }
        if ($type !== null) {
            $qb->andWhere('a.type = :type')->setParameter('type', $type);
        }

        return $qb->getQuery()->getResult();
    }

    public function getUserDisplay(User $user): array
    {
        $em = $this->getEntityManager();

        $events = $em
            ->createQueryBuilder()
            ->select('e.id')
            ->from(Event::class, 'e')
            ->innerJoin('e.rsvp', 'u')
            ->where('u.id = :userId')
            ->setParameter('userId', $user->getId())
            ->getQuery()
            ->getSingleColumnResult();

        $following = $em
            ->createQueryBuilder()
            ->select('f.id')
            ->from(User::class, 'u')
            ->innerJoin('u.following', 'f')
            ->where('u.id = :userId')
            ->setParameter('userId', $user->getId())
            ->getQuery()
            ->getSingleColumnResult();

        $userActivities = $this
            ->createQueryBuilder('a')
            ->leftJoin('a.user', 'u')
            ->addSelect('u')
            ->where('a.type IN (:types)')
            ->setParameter('types', [
                ChangedUsername::TYPE,
                EventImageUploaded::TYPE,
                UpdatedProfilePicture::TYPE,
                BlockedUser::TYPE,
                UnblockedUser::TYPE,
                FollowedUser::TYPE,
                RsvpYes::TYPE,
            ])
            ->getQuery()
            ->getResult();

        $activityIds = [];
        foreach ($userActivities as $userActivity) {
            $activityUserId = $userActivity->getUser()->getId();
            switch ($userActivity->getType()) {
                case ChangedUsername::TYPE:
                    if (in_array($activityUserId, $following)) {
                        $activityIds[] = $userActivity->getId();
                    }
                    break;

                case EventImageUploaded::TYPE:
                    $eventId = $userActivity->getMeta()['event_id'];
                    if (in_array($activityUserId, $following) || in_array($eventId, $events)) {
                        $activityIds[] = $userActivity->getId();
                    }
                    break;

                case UpdatedProfilePicture::TYPE:
                    if (in_array($activityUserId, $following) || $user->getId() === $activityUserId) {
                        $activityIds[] = $userActivity->getId();
                    }
                    break;

                case BlockedUser::TYPE:
                case UnblockedUser::TYPE:
                    if ($user->getId() === $activityUserId) {
                        $activityIds[] = $userActivity->getId();
                    }
                    break;

                case RsvpYes::TYPE:
                    if (in_array($activityUserId, $following)) {
                        $activityIds[] = $userActivity->getId();
                    }
                    break;

                case FollowedUser::TYPE:
                    $targetUserId = $userActivity->getMeta()['user_id'] ?? null;
                    if ($user->getId() === $targetUserId) {
                        $activityIds[] = $userActivity->getId();
                    }
                    break;
            }
        }

        if ($activityIds === []) {
            return [];
        }

        return $this
            ->createQueryBuilder('a')
            ->leftJoin('a.user', 'u')
            ->addSelect('u')
            ->leftJoin('u.image', 'i')
            ->addSelect('i')
            ->where('a.id IN (:ids)')
            ->orderBy('a.createdAt', SortDirection::Descending)
            ->setParameter('ids', $activityIds)
            ->getQuery()
            ->getResult();
    }

    /**
     * @param array<int>|null $restrictToUserIds
     * @return array{yes: int, no: int, total: int}
     */
    public function getRsvpStats(DateTimeImmutable $start, DateTimeImmutable $end, ?array $restrictToUserIds = null): array
    {
        if ($restrictToUserIds === []) {
            return ['yes' => 0, 'no' => 0, 'total' => 0];
        }

        $yes = $this->countByType(RsvpYes::TYPE, $start, $end, $restrictToUserIds);
        $no = $this->countByType(RsvpNo::TYPE, $start, $end, $restrictToUserIds);

        return [
            'yes' => $yes,
            'no' => $no,
            'total' => $yes + $no,
        ];
    }

    /**
     * @param array<int>|null $restrictToUserIds
     * @return array<string, int> Day name => login count
     */
    public function getLoginTrend(DateTimeImmutable $start, DateTimeImmutable $end, ?array $restrictToUserIds = null): array
    {
        $days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        $trend = array_fill_keys($days, 0);

        if ($restrictToUserIds === []) {
            return $trend;
        }

        $qb = $this
            ->getEntityManager()
            ->createQueryBuilder()
            ->select("DATE_FORMAT(a.createdAt, '%W') AS day", 'COUNT(a.id) as count')
            ->from(Activity::class, 'a')
            ->where('a.type = :type')
            ->andWhere('a.createdAt >= :start')
            ->andWhere('a.createdAt <= :end')
            ->setParameter('type', Login::TYPE)
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->groupBy('day');

        if ($restrictToUserIds !== null) {
            $qb->andWhere('IDENTITY(a.user) IN (:userIds)')->setParameter('userIds', $restrictToUserIds);
        }

        foreach ($qb->getQuery()->getArrayResult() as $row) {
            $trend[(string) $row['day']] = (int) $row['count'];
        }

        return $trend;
    }

    /**
     * @param array<int>|null $restrictToUserIds
     * @return array<string, int>
     */
    public function getRsvpYesTrend(DateTimeImmutable $start, DateTimeImmutable $end, ?array $restrictToUserIds = null): array
    {
        $days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        $trend = array_fill_keys($days, 0);

        if ($restrictToUserIds === []) {
            return $trend;
        }

        $qb = $this
            ->getEntityManager()
            ->createQueryBuilder()
            ->select("DATE_FORMAT(a.createdAt, '%W') AS day", 'COUNT(a.id) AS count')
            ->from(Activity::class, 'a')
            ->where('a.type = :type')
            ->andWhere('a.createdAt >= :start')
            ->andWhere('a.createdAt <= :end')
            ->setParameter('type', RsvpYes::TYPE)
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->groupBy('day');

        if ($restrictToUserIds !== null) {
            $qb->andWhere('IDENTITY(a.user) IN (:userIds)')->setParameter('userIds', $restrictToUserIds);
        }

        foreach ($qb->getQuery()->getArrayResult() as $row) {
            $trend[(string) $row['day']] = (int) $row['count'];
        }

        return $trend;
    }

    /**
     * @param array<int>|null $restrictToUserIds
     * @return array{labels: list<string>, logins: list<int>, rsvps: list<int>, newMembers: list<int>}
     */
    public function getActivityTrend(DateTimeImmutable $start, DateTimeImmutable $end, ?array $restrictToUserIds = null): array
    {
        $labels = [];
        $cursor = $start;
        while ($cursor <= $end) {
            $labels[] = $cursor->format('Y-m-d');
            $cursor = $cursor->modify('+1 day');
        }

        $emptyByDay = array_fill_keys($labels, 0);

        if ($restrictToUserIds === []) {
            return [
                'labels' => $labels,
                'logins' => array_values($emptyByDay),
                'rsvps' => array_values($emptyByDay),
                'newMembers' => array_values($emptyByDay),
            ];
        }

        $logins = $this->countByDay(Login::TYPE, $start, $end, $restrictToUserIds, $emptyByDay);

        $yes = $this->countByDay(RsvpYes::TYPE, $start, $end, $restrictToUserIds, $emptyByDay);
        $no = $this->countByDay(RsvpNo::TYPE, $start, $end, $restrictToUserIds, $emptyByDay);
        $rsvps = $emptyByDay;
        foreach ($rsvps as $day => $_) {
            $rsvps[$day] = ($yes[$day] ?? 0) + ($no[$day] ?? 0);
        }

        $newMembersQb = $this
            ->getEntityManager()
            ->createQueryBuilder()
            ->select("DATE_FORMAT(u.createdAt, '%Y-%m-%d') AS day", 'COUNT(u.id) AS count')
            ->from(\App\Entity\User::class, 'u')
            ->where('u.createdAt >= :start')
            ->andWhere('u.createdAt <= :end')
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->groupBy('day');

        if ($restrictToUserIds !== null) {
            $newMembersQb->andWhere('u.id IN (:userIds)')->setParameter('userIds', $restrictToUserIds);
        }

        $newMembers = $emptyByDay;
        foreach ($newMembersQb->getQuery()->getArrayResult() as $row) {
            $newMembers[(string) $row['day']] = (int) $row['count'];
        }

        return [
            'labels' => $labels,
            'logins' => array_values($logins),
            'rsvps' => array_values($rsvps),
            'newMembers' => array_values($newMembers),
        ];
    }

    /**
     * @param array<int>|null $restrictToUserIds
     */
    private function countByType(string $type, DateTimeImmutable $start, DateTimeImmutable $end, ?array $restrictToUserIds): int
    {
        $qb = $this
            ->createQueryBuilder('a')
            ->select('COUNT(a.id)')
            ->where('a.type = :type')
            ->andWhere('a.createdAt >= :start')
            ->andWhere('a.createdAt <= :end')
            ->setParameter('type', $type)
            ->setParameter('start', $start)
            ->setParameter('end', $end);

        if ($restrictToUserIds !== null) {
            $qb->andWhere('IDENTITY(a.user) IN (:userIds)')->setParameter('userIds', $restrictToUserIds);
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * @param array<int>|null $restrictToUserIds
     * @param array<string, int> $emptyByDay
     * @return array<string, int>
     */
    private function countByDay(string $type, DateTimeImmutable $start, DateTimeImmutable $end, ?array $restrictToUserIds, array $emptyByDay): array
    {
        $qb = $this
            ->getEntityManager()
            ->createQueryBuilder()
            ->select("DATE_FORMAT(a.createdAt, '%Y-%m-%d') AS day", 'COUNT(a.id) AS count')
            ->from(Activity::class, 'a')
            ->where('a.type = :type')
            ->andWhere('a.createdAt >= :start')
            ->andWhere('a.createdAt <= :end')
            ->setParameter('type', $type)
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->groupBy('day');

        if ($restrictToUserIds !== null) {
            $qb->andWhere('IDENTITY(a.user) IN (:userIds)')->setParameter('userIds', $restrictToUserIds);
        }

        $byDay = $emptyByDay;
        foreach ($qb->getQuery()->getArrayResult() as $row) {
            $byDay[(string) $row['day']] = (int) $row['count'];
        }

        return $byDay;
    }

    /**
     * @param list<string> $keys meta keys whose values are blanked
     */
    public function blankMetaBefore(string $type, array $keys, DateTimeImmutable $cutoff): int
    {
        $assignments = [];
        $filled = [];
        $params = ['type' => $type, 'cutoff' => $cutoff];
        $types = ['cutoff' => Types::DATETIME_IMMUTABLE];
        foreach (array_values($keys) as $index => $key) {
            $assignments[] = sprintf(":path%d, ''", $index);
            $filled[] = sprintf("COALESCE(JSON_UNQUOTE(JSON_EXTRACT(meta, :path%d)), '') <> ''", $index);
            $params['path' . $index] = '$.' . $key;
        }

        return (int) $this
            ->getEntityManager()
            ->getConnection()
            ->executeStatement(
                sprintf(
                    'UPDATE activity SET meta = JSON_SET(meta, %s) WHERE type = :type AND created_at < :cutoff AND (%s)',
                    implode(', ', $assignments),
                    implode(' OR ', $filled),
                ),
                $params,
                $types,
            );
    }

    public function deleteOfTypeBefore(string $type, DateTimeImmutable $cutoff): int
    {
        return (int) $this
            ->createQueryBuilder('a')
            ->delete()
            ->where('a.type = :type')
            ->andWhere('a.createdAt < :cutoff')
            ->setParameter('type', $type)
            ->setParameter('cutoff', $cutoff)
            ->getQuery()
            ->execute();
    }

    public function deleteForUser(int $userId): int
    {
        return (int) $this
            ->createQueryBuilder('a')
            ->delete()
            ->where('IDENTITY(a.user) = :user')
            ->setParameter('user', $userId)
            ->getQuery()
            ->execute();
    }
}
