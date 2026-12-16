<?php declare(strict_types=1);

namespace App\Repository;

use App\Entity\Comment;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;

/**
 * @extends ServiceEntityRepository<Comment>
 */
class CommentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Comment::class);
    }

    /**
     * @return array<Comment>
     */
    public function findForTarget(string $targetType, int $targetId): array
    {
        return $this
            ->createQueryBuilder('c')
            ->leftJoin('c.user', 'u')
            ->addSelect('u')
            ->leftJoin('u.image', 'i')
            ->addSelect('i')
            ->leftJoin('c.attachments', 'a')
            ->addSelect('a')
            ->where('c.targetType = :targetType')
            ->andWhere('c.targetId = :targetId')
            ->setParameter('targetType', $targetType)
            ->setParameter('targetId', $targetId)
            ->orderBy('c.createdAt', SortDirection::Descending)
            ->addOrderBy('c.id', SortDirection::Descending)
            ->addOrderBy('a.position', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * @param int|null $before only comments older than this id
     * @return array<Comment>
     */
    public function findForTargetBefore(string $targetType, int $targetId, ?int $before, int $limit): array
    {
        $qb = $this
            ->createQueryBuilder('c')
            ->leftJoin('c.user', 'u')
            ->addSelect('u')
            ->leftJoin('u.image', 'i')
            ->addSelect('i')
            ->where('c.targetType = :targetType')
            ->andWhere('c.targetId = :targetId')
            ->setParameter('targetType', $targetType)
            ->setParameter('targetId', $targetId)
            ->orderBy('c.id', SortDirection::Descending)
            ->setMaxResults($limit);

        if ($before !== null) {
            $qb->andWhere('c.id < :before')->setParameter('before', $before);
        }

        return $qb->getQuery()->getResult();
    }

    public function deleteForTarget(string $targetType, int $targetId): int
    {
        return (int) $this
            ->createQueryBuilder('c')
            ->delete()
            ->where('c.targetType = :targetType')
            ->andWhere('c.targetId = :targetId')
            ->setParameter('targetType', $targetType)
            ->setParameter('targetId', $targetId)
            ->getQuery()
            ->execute();
    }

    public function countForTarget(string $targetType, int $targetId): int
    {
        return (int) $this
            ->createQueryBuilder('c')
            ->select('COUNT(c.id)')
            ->where('c.targetType = :targetType')
            ->andWhere('c.targetId = :targetId')
            ->setParameter('targetType', $targetType)
            ->setParameter('targetId', $targetId)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @return array<int, int> comment count keyed by target id
     */
    public function countPerTargetForType(string $targetType): array
    {
        $rows = $this
            ->createQueryBuilder('c')
            ->select('c.targetId AS targetId, COUNT(c.id) AS total')
            ->where('c.targetType = :targetType')
            ->setParameter('targetType', $targetType)
            ->groupBy('c.targetId')
            ->getQuery()
            ->getScalarResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row['targetId']] = (int) $row['total'];
        }

        return $counts;
    }

    /**
     * @return list<Comment>
     */
    public function findNewForTargetType(string $targetType, int $afterId, DateTimeImmutable $createdUntil, int $limit): array
    {
        return $this
            ->createQueryBuilder('c')
            ->leftJoin('c.user', 'u')
            ->addSelect('u')
            ->where('c.targetType = :targetType')
            ->andWhere('c.id > :afterId')
            ->andWhere('c.createdAt <= :createdUntil')
            ->setParameter('targetType', $targetType)
            ->setParameter('afterId', $afterId)
            ->setParameter('createdUntil', $createdUntil)
            ->orderBy('c.id', SortDirection::Ascending)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function findHighestId(): int
    {
        return (int) $this->createQueryBuilder('c')->select('MAX(c.id)')->getQuery()->getSingleScalarResult();
    }

    /**
     * @param array<int>|null $restrictToTargetIds null = no restriction
     * @return array<Comment>
     */
    public function findRecentForTargetType(string $targetType, int $limit, ?array $restrictToTargetIds = null): array
    {
        $qb = $this
            ->createQueryBuilder('c')
            ->leftJoin('c.user', 'u')
            ->addSelect('u')
            ->where('c.targetType = :targetType')
            ->setParameter('targetType', $targetType)
            ->orderBy('c.createdAt', SortDirection::Descending)
            ->setMaxResults($limit);

        if ($restrictToTargetIds !== null) {
            if ($restrictToTargetIds === []) {
                return [];
            }
            $qb->andWhere('c.targetId IN (:targetIds)')->setParameter('targetIds', $restrictToTargetIds);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * @param array<int>|null $restrictToTargetIds null = no restriction
     * @return list<Comment>
     */
    public function findMatchingForTargetType(string $targetType, string $pattern, ?array $restrictToTargetIds, int $limit): array
    {
        if ($restrictToTargetIds === []) {
            return [];
        }

        $qb = $this
            ->createQueryBuilder('c')
            ->leftJoin('c.user', 'u')
            ->addSelect('u')
            ->where('c.targetType = :targetType')
            ->andWhere('c.content LIKE :pattern OR c.id IN (SELECT IDENTITY(a.comment) FROM App\Entity\CommentAttachment a WHERE a.originalName LIKE :pattern)')
            ->setParameter('targetType', $targetType)
            ->setParameter('pattern', $pattern)
            ->orderBy('c.createdAt', SortDirection::Descending)
            ->addOrderBy('c.id', SortDirection::Descending)
            ->setMaxResults($limit);

        if ($restrictToTargetIds !== null) {
            $qb->andWhere('c.targetId IN (:targetIds)')->setParameter('targetIds', $restrictToTargetIds);
        }

        return array_values($qb->getQuery()->getResult());
    }

    /**
     * @return list<array{userId: int, createdAt: DateTimeImmutable}> oldest first, comments of removed accounts left out
     */
    public function findAuthorTimeline(string $targetType, int $targetId): array
    {
        $rows = $this
            ->createQueryBuilder('c')
            ->select('IDENTITY(c.user) AS userId, c.createdAt AS createdAt')
            ->where('c.targetType = :targetType')
            ->andWhere('c.targetId = :targetId')
            ->andWhere('c.user IS NOT NULL')
            ->setParameter('targetType', $targetType)
            ->setParameter('targetId', $targetId)
            ->orderBy('c.createdAt', SortDirection::Ascending)
            ->addOrderBy('c.id', SortDirection::Ascending)
            ->getQuery()
            ->getArrayResult();

        $timeline = [];
        foreach ($rows as $row) {
            $timeline[] = ['userId' => (int) $row['userId'], 'createdAt' => $row['createdAt']];
        }

        return $timeline;
    }
}
