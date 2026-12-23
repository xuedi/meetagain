<?php declare(strict_types=1);

namespace App\Repository;

use App\Entity\RsvpGuest;
use App\Entity\User;
use App\Entity\UserBlock;
use App\Enum\UserRole;
use App\Enum\UserStatus;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Override;
use SensitiveParameter;
use SortDirection;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * @extends ServiceEntityRepository<User>
 */
class UserRepository extends ServiceEntityRepository implements PasswordUpgraderInterface, ResetInterface
{
    private ?array $userNameList = null;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    /**
     * @return array<int, ?string>
     */
    public function getUserNameList(): array
    {
        if ($this->userNameList !== null) {
            return $this->userNameList;
        }

        $result = $this->createQueryBuilder('u')->select('u.id', 'u.name', 'u.status')->getQuery()->getArrayResult();

        $this->userNameList = [];
        foreach ($result as $row) {
            $status = $row['status'] instanceof UserStatus ? $row['status'] : UserStatus::tryFrom((int) $row['status']);
            $this->userNameList[(int) $row['id']] = $status === UserStatus::Deleted ? null : $row['name'];
        }

        return $this->userNameList;
    }

    /**
     * @return iterable<User>
     */
    public function iterateAll(): iterable
    {
        return $this->createQueryBuilder('u')->getQuery()->toIterable();
    }

    public function getFollowers(User $user, bool $excludeFriends = false): array
    {
        if ($excludeFriends === false) {
            return $user->getFollowers()->toArray();
        }
        $friendLessList = [];
        $following = $user->getFollowing();
        foreach ($user->getFollowers() as $follower) {
            if ($following->contains($follower)) {
                continue;
            }

            $friendLessList[] = $follower;
        }

        return $friendLessList;
    }

    public function getFollowing(User $user, bool $excludeFriends = false): array
    {
        if ($excludeFriends === false) {
            return $user->getFollowing()->toArray();
        }
        $friendLessList = [];
        $followers = $user->getFollowers();
        foreach ($user->getFollowing() as $follow) {
            if ($followers->contains($follow)) {
                continue;
            }

            $friendLessList[] = $follow;
        }

        return $friendLessList;
    }

    public function getFriends(User $user): array
    {
        $friendList = [];
        $followers = $user->getFollowers();
        foreach ($user->getFollowing() as $follow) {
            if (!$followers->contains($follow)) {
                continue;
            }

            $friendList[] = $follow;
        }

        return $friendList;
    }

    #[Override]
    public function upgradePassword(PasswordAuthenticatedUserInterface $user, #[SensitiveParameter] string $newHashedPassword): void
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(sprintf('Instances of "%s" are not supported.', $user::class));
        }

        $user->setPassword($newHashedPassword);
        $this->getEntityManager()->persist($user);
        $this->getEntityManager()->flush();
    }

    /**
     * @param array<int>|null $restrictToUserIds Optional user ID filter
     */
    public function findActivePublicMembers(int $limit = 500, int $offset = 0, ?array $restrictToUserIds = null): array
    {
        if ($restrictToUserIds === []) {
            return [];
        }

        return $this
            ->buildActiveMembersQuery(excludeIds: [], restrictToUserIds: $restrictToUserIds, excludeSystemUser: false, limit: $limit, offset: $offset)
            ->getQuery()
            ->getResult();
    }

    /**
     * @param int[] $excludeIds User IDs to exclude from results (e.g., blocked users)
     * @param array<int>|null $restrictToUserIds Optional user ID filter
     */
    public function findActiveMembers(int $limit = 500, int $offset = 0, array $excludeIds = [], ?array $restrictToUserIds = null): array
    {
        if ($restrictToUserIds === []) {
            return [];
        }

        return $this
            ->buildActiveMembersQuery(excludeIds: $excludeIds, restrictToUserIds: $restrictToUserIds, excludeSystemUser: false, limit: $limit, offset: $offset)
            ->getQuery()
            ->getResult();
    }

    /**
     * @param array<int>|null $restrictToUserIds Optional user ID filter
     */
    public function getNumberOfActivePublicMembers(?array $restrictToUserIds = null): int
    {
        if ($restrictToUserIds === []) {
            return 0;
        }

        $qb = $this->buildActiveMembersQuery(excludeIds: [], restrictToUserIds: $restrictToUserIds, excludeSystemUser: false);

        $qb->select('COUNT(u.id)');

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * @param int[] $excludeIds User IDs to exclude from count (e.g., blocked users)
     * @param array<int>|null $restrictToUserIds Optional user ID filter
     */
    public function getNumberOfActiveMembers(array $excludeIds = [], ?array $restrictToUserIds = null): int
    {
        if ($restrictToUserIds === []) {
            return 0;
        }

        $qb = $this->buildActiveMembersQuery(excludeIds: $excludeIds, restrictToUserIds: $restrictToUserIds, excludeSystemUser: true);

        $qb->select('COUNT(u.id)');

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * @param int[] $excludeIds User IDs to exclude
     * @param array<int>|null $restrictToUserIds Optional user ID filter
     */
    private function buildActiveMembersQuery(
        array $excludeIds = [],
        ?array $restrictToUserIds = null,
        bool $excludeSystemUser = false,
        ?int $limit = null,
        ?int $offset = null,
    ): QueryBuilder {
        $qb = $this
            ->createQueryBuilder('u')
            ->select('u, i')
            ->leftJoin('u.image', 'i')
            ->where('u.status = :status')
            ->andWhere('u.public = :public')
            ->setParameter('status', UserStatus::Active)
            ->setParameter('public', true)
            ->orderBy('u.createdAt', SortDirection::Ascending);

        if ($limit !== null) {
            $qb->setMaxResults($limit);
        }

        if ($offset !== null) {
            $qb->setFirstResult($offset);
        }

        if ($excludeSystemUser) {
            $qb->andWhere('u.id <> 1');
        }

        if ($excludeIds !== []) {
            $qb->andWhere('u.id NOT IN (:excludeIds)')->setParameter('excludeIds', $excludeIds);
        }

        if ($restrictToUserIds !== null) {
            $qb->andWhere('u.id IN (:userIds)')->setParameter('userIds', $restrictToUserIds);
        }

        return $qb;
    }

    /**
     * @param  list<int>|null $among
     * @return list<int>
     */
    public function findActiveIdsRegisteredBefore(DateTimeImmutable $moment, ?array $among = null): array
    {
        $qb = $this
            ->createQueryBuilder('u')
            ->select('u.id')
            ->where('u.status = :status')
            ->andWhere('u.role <> :system')
            ->andWhere('u.createdAt < :moment')
            ->setParameter('status', UserStatus::Active)
            ->setParameter('system', UserRole::System)
            ->setParameter('moment', $moment);
        if ($among !== null) {
            $qb->andWhere('u.id IN (:among)')->setParameter('among', $among);
        }

        return array_map(intval(...), $qb->getQuery()->getSingleColumnResult());
    }

    public function resolveUserName(int $userId): ?string
    {
        $name = $this->getUserNameList()[$userId] ?? null;

        return $name === '' ? null : $name;
    }

    public function findOneByEmailIgnoreCase(string $email): ?User
    {
        return $this
            ->createQueryBuilder('u')
            ->where('LOWER(u.email) = :email')
            ->setParameter('email', mb_strtolower(trim($email)))
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function getOldRegistrations(DateTimeImmutable $registeredBefore, DateTimeImmutable $linkExpiredBefore)
    {
        return $this
            ->unconfirmedRegistrations()
            ->andWhere('u.createdAt < :registeredBefore')
            ->andWhere('u.regcodeExpiresAt IS NULL OR u.regcodeExpiresAt < :linkExpiredBefore')
            ->setParameter('registeredBefore', $registeredBefore)
            ->setParameter('linkExpiredBefore', $linkExpiredBefore)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<User>
     */
    public function findUnconfirmedRegistrations(): array
    {
        return $this->unconfirmedRegistrations()->orderBy('u.createdAt', SortDirection::Ascending)->getQuery()->getResult();
    }

    private function unconfirmedRegistrations(): QueryBuilder
    {
        return $this
            ->createQueryBuilder('u')
            ->where('u.regcode IS NOT NULL')
            ->andWhere('u.status = :status')
            ->setParameter('status', UserStatus::Registered->value);
    }

    /**
     * @return array<string, int>
     */
    public function getAllUserChoice(): array
    {
        $result = $this->createQueryBuilder('u')->select('u.id', 'u.name')->getQuery()->getArrayResult();

        return array_column($result, 'id', 'name');
    }

    /**
     * @return array<string, int> Count of users per status
     */
    public function getStatusBreakdown(): array
    {
        /** @var list<array{status: UserStatus, cnt: int|string}> $result */
        $result = $this->createQueryBuilder('u')->select('u.status, COUNT(u.id) as cnt')->groupBy('u.status')->getQuery()->getResult();

        $breakdown = [];
        foreach (UserStatus::cases() as $status) {
            $breakdown[$status->name] = 0;
        }
        foreach ($result as $row) {
            $status = $row['status'];
            $breakdown[$status->name] = (int) $row['cnt'];
        }

        return $breakdown;
    }

    /**
     * @param array<int>|null $restrictToUserIds
     */
    public function getRecentlyActiveCount(int $days = 7, ?array $restrictToUserIds = null): int
    {
        if ($restrictToUserIds === []) {
            return 0;
        }

        $qb = $this
            ->createQueryBuilder('u')
            ->select('COUNT(u.id)')
            ->where('u.lastLogin > :date')
            ->setParameter('date', new DateTimeImmutable('-' . $days . ' days'));

        if ($restrictToUserIds !== null) {
            $qb->andWhere('u.id IN (:userIds)')->setParameter('userIds', $restrictToUserIds);
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * @param array<int>|null $restrictToUserIds
     */
    public function countCreatedSince(DateTimeImmutable $since, ?array $restrictToUserIds = null): int
    {
        if ($restrictToUserIds === []) {
            return 0;
        }

        $qb = $this->createQueryBuilder('u')->select('COUNT(u.id)')->where('u.createdAt >= :since')->setParameter('since', $since);

        if ($restrictToUserIds !== null) {
            $qb->andWhere('u.id IN (:userIds)')->setParameter('userIds', $restrictToUserIds);
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * @param array<int>|null $restrictToUserIds
     * @return array<User>
     */
    public function findActiveCreatedSince(DateTimeImmutable $since, int $limit, ?array $restrictToUserIds = null): array
    {
        if ($restrictToUserIds === []) {
            return [];
        }

        $qb = $this
            ->createQueryBuilder('u')
            ->where('u.createdAt >= :since')
            ->andWhere('u.status = :status')
            ->setParameter('since', $since)
            ->setParameter('status', UserStatus::Active)
            ->orderBy('u.createdAt', SortDirection::Descending)
            ->setMaxResults($limit);

        if ($restrictToUserIds !== null) {
            $qb->andWhere('u.id IN (:userIds)')->setParameter('userIds', $restrictToUserIds);
        }

        return $qb->getQuery()->getResult();
    }

    public function getUnverifiedCount(): int
    {
        return (int) $this
            ->createQueryBuilder('u')
            ->select('COUNT(u.id)')
            ->where('u.status = :status')
            ->setParameter('status', UserStatus::EmailVerified)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @return list<User>
     */
    public function findExpiredSuspensions(DateTimeImmutable $now): array
    {
        return $this
            ->createQueryBuilder('u')
            ->where('u.status = :status')
            ->andWhere('u.blockedUntil IS NOT NULL')
            ->andWhere('u.blockedUntil <= :now')
            ->setParameter('status', UserStatus::Blocked)
            ->setParameter('now', $now)
            ->getQuery()
            ->getResult();
    }

    public function findNextSuspensionEndAfter(DateTimeImmutable $after): ?DateTimeImmutable
    {
        $blockedUntil = $this
            ->createQueryBuilder('u')
            ->select('MIN(u.blockedUntil)')
            ->where('u.status = :status')
            ->andWhere('u.blockedUntil > :after')
            ->setParameter('status', UserStatus::Blocked)
            ->setParameter('after', $after)
            ->getQuery()
            ->getSingleScalarResult();

        return $blockedUntil === null ? null : new DateTimeImmutable((string) $blockedUntil);
    }

    /**
     * @return list<User>
     */
    public function findByStatus(UserStatus $status): array
    {
        return $this
            ->createQueryBuilder('u')
            ->where('u.status = :status')
            ->setParameter('status', $status)
            ->orderBy('u.createdAt', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * @param array<int>|null $restrictToUserIds
     * @return array{total: int}
     */
    public function getSocialNetworkStats(DateTimeImmutable $weekStart, ?array $restrictToUserIds = null): array
    {
        $em = $this->getEntityManager();

        if ($restrictToUserIds === []) {
            return ['total' => 0];
        }

        if ($restrictToUserIds !== null) {
            $count = (int) $em
                ->createQueryBuilder()
                ->select('COUNT(f.id)')
                ->from(User::class, 'u')
                ->innerJoin('u.following', 'f')
                ->where('u.id IN (:ids)')
                ->andWhere('f.id IN (:ids)')
                ->setParameter('ids', $restrictToUserIds)
                ->getQuery()
                ->getSingleScalarResult();
            return ['total' => $count];
        }

        $total = (int) $em
            ->createQueryBuilder()
            ->select('COUNT(f.id)')
            ->from(User::class, 'u')
            ->innerJoin('u.following', 'f')
            ->getQuery()
            ->getSingleScalarResult();

        return [
            'total' => $total,
        ];
    }

    /**
     * @return array{following: int, followers: int, rsvp: int}
     */
    public function getSocialCounts(User $user): array
    {
        $em = $this->getEntityManager();
        $userId = $user->getId();

        $followingCount = (int) $em
            ->createQueryBuilder()
            ->select('COUNT(f.id)')
            ->from(User::class, 'u')
            ->innerJoin('u.following', 'f')
            ->where('u.id = :userId')
            ->setParameter('userId', $userId)
            ->getQuery()
            ->getSingleScalarResult();

        $followersCount = (int) $em
            ->createQueryBuilder()
            ->select('COUNT(f.id)')
            ->from(User::class, 'u')
            ->innerJoin('u.followers', 'f')
            ->where('u.id = :userId')
            ->setParameter('userId', $userId)
            ->getQuery()
            ->getSingleScalarResult();

        $rsvpCount = (int) $em
            ->createQueryBuilder()
            ->select('COUNT(e.id)')
            ->from(\App\Entity\Event::class, 'e')
            ->innerJoin('e.rsvp', 'u')
            ->where('u.id = :userId')
            ->setParameter('userId', $userId)
            ->getQuery()
            ->getSingleScalarResult();

        return [
            'following' => $followingCount,
            'followers' => $followersCount,
            'rsvp' => $rsvpCount,
        ];
    }

    // notificationSettings.announcements is a JSON column, so that filter runs in PHP downstream
    /** @return list<User> */
    public function findAnnouncementSubscribers(): array
    {
        return $this
            ->createQueryBuilder('u')
            ->where('u.status = :status')
            ->andWhere('u.notification = :notificationEnabled')
            ->setParameter('status', UserStatus::Active)
            ->setParameter('notificationEnabled', true)
            ->getQuery()
            ->getResult();
    }

    public function getLatestPendingCreatedAt(): ?DateTimeImmutable
    {
        $result = $this
            ->createQueryBuilder('u')
            ->select('MAX(u.createdAt)')
            ->where('u.status = :status')
            ->setParameter('status', UserStatus::EmailVerified)
            ->getQuery()
            ->getSingleScalarResult();

        return $result !== null ? new DateTimeImmutable((string) $result) : null;
    }

    /**
     * @return User[]
     */
    public function findAdminUsers(): array
    {
        return $this
            ->createQueryBuilder('u')
            ->where('u.role = :role')
            ->andWhere('u.status = :status')
            ->andWhere('u.email IS NOT NULL')
            ->setParameter('role', UserRole::Admin)
            ->setParameter('status', UserStatus::Active)
            ->getQuery()
            ->getResult();
    }

    public function findAllForAdmin(?array $restrictToUserIds = null): array
    {
        if ($restrictToUserIds === []) {
            return [];
        }

        $qb = $this
            ->createQueryBuilder('u')
            ->select('u, i')
            ->leftJoin('u.image', 'i')
            ->orderBy('u.status', SortDirection::Ascending)
            ->addOrderBy('u.createdAt', SortDirection::Descending);

        if ($restrictToUserIds !== null) {
            $qb->andWhere('u.id IN (:userIds)')->setParameter('userIds', $restrictToUserIds);
        }

        return $qb->getQuery()->getResult();
    }

    public function consumeRegcode(User $user, #[SensitiveParameter] string $code): bool
    {
        $claimed = $this
            ->createQueryBuilder('u')
            ->update()
            ->set('u.regcode', 'NULL')
            ->set('u.regcodeExpiresAt', 'NULL')
            ->where('u.id = :id')
            ->andWhere('u.regcode = :code')
            ->setParameter('id', $user->getId())
            ->setParameter('code', $code)
            ->getQuery()
            ->execute();

        if ($claimed !== 1) {
            return false;
        }

        $user->setRegcode(null);
        $user->setRegcodeExpiresAt(null);

        return true;
    }

    public function reset(): void
    {
        $this->userNameList = null;
    }

    public function deleteRelations(User $user): void
    {
        foreach ($user->getRsvpEvents()->toArray() as $event) {
            $event->removeRsvp($user);
            $user->removeRsvpEvent($event);
        }
        foreach ($user->getFollowers()->toArray() as $follower) {
            $follower->removeFollowing($user);
        }
        $user->getFollowing()->clear();

        $em = $this->getEntityManager();
        $em->flush();
        $em->createQuery(sprintf('DELETE FROM %s g WHERE g.user = :user', RsvpGuest::class))->setParameter('user', $user)->execute();
        $em->createQuery(sprintf('DELETE FROM %s b WHERE b.blocker = :user OR b.blocked = :user', UserBlock::class))->setParameter('user', $user)->execute();
    }

    /**
     * @return list<User>
     */
    public function findErasable(DateTimeImmutable $requestedBefore): array
    {
        return $this
            ->createQueryBuilder('u')
            ->where('u.status = :deleted')
            ->andWhere('u.deletionRequestedAt IS NOT NULL')
            ->andWhere('u.deletionRequestedAt < :cutoff')
            ->setParameter('deleted', UserStatus::Deleted)
            ->setParameter('cutoff', $requestedBefore)
            ->getQuery()
            ->getResult();
    }
}
