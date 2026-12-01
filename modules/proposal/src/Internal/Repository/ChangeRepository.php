<?php declare(strict_types=1);

namespace Module\Proposal\Internal\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Module\Proposal\Contract\Status;
use Module\Proposal\Internal\Entity\Change;
use SortDirection;

/** @extends ServiceEntityRepository<Change> */
class ChangeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Change::class);
    }

    /** @return Change[] */
    public function findPending(): array
    {
        return $this
            ->createQueryBuilder('cp')
            ->where('cp.status = :status')
            ->setParameter('status', Status::Pending)
            ->orderBy('cp.createdAt', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /** @return Change[] */
    public function findPendingForTargetType(string $targetType): array
    {
        return $this
            ->createQueryBuilder('cp')
            ->where('cp.status = :status')
            ->andWhere('cp.targetType = :targetType')
            ->setParameter('status', Status::Pending)
            ->setParameter('targetType', $targetType)
            ->orderBy('cp.createdAt', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /** @return Change[] */
    public function findPendingForTarget(string $targetType, int $targetId): array
    {
        return $this
            ->createQueryBuilder('cp')
            ->where('cp.status = :status')
            ->andWhere('cp.targetType = :targetType')
            ->andWhere('cp.targetId = :targetId')
            ->setParameter('status', Status::Pending)
            ->setParameter('targetType', $targetType)
            ->setParameter('targetId', $targetId)
            ->orderBy('cp.createdAt', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /** @return list<int> */
    public function pendingTargetIds(string $targetType): array
    {
        $rows = $this
            ->createQueryBuilder('cp')
            ->select('DISTINCT cp.targetId')
            ->where('cp.status = :status')
            ->andWhere('cp.targetType = :targetType')
            ->setParameter('status', Status::Pending)
            ->setParameter('targetType', $targetType)
            ->getQuery()
            ->getSingleColumnResult();

        return array_map(intval(...), $rows);
    }

    public function countPendingForTargetType(string $targetType): int
    {
        return (int) $this
            ->createQueryBuilder('cp')
            ->select('COUNT(cp.id)')
            ->where('cp.status = :status')
            ->andWhere('cp.targetType = :targetType')
            ->setParameter('status', Status::Pending)
            ->setParameter('targetType', $targetType)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countPendingForTarget(string $targetType, int $targetId): int
    {
        return (int) $this
            ->createQueryBuilder('cp')
            ->select('COUNT(cp.id)')
            ->where('cp.status = :status')
            ->andWhere('cp.targetType = :targetType')
            ->andWhere('cp.targetId = :targetId')
            ->setParameter('status', Status::Pending)
            ->setParameter('targetType', $targetType)
            ->setParameter('targetId', $targetId)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function removeForTarget(string $targetType, int $targetId): void
    {
        $this
            ->createQueryBuilder('cp')
            ->delete()
            ->where('cp.targetType = :targetType')
            ->andWhere('cp.targetId = :targetId')
            ->setParameter('targetType', $targetType)
            ->setParameter('targetId', $targetId)
            ->getQuery()
            ->execute();
    }
}
