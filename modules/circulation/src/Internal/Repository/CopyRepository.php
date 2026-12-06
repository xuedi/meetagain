<?php declare(strict_types=1);

namespace Module\Circulation\Internal\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Module\Circulation\Contract\CopyStatus;
use Module\Circulation\Internal\Entity\Copy;
use SortDirection;

/**
 * @extends ServiceEntityRepository<Copy>
 */
class CopyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Copy::class);
    }

    /**
     * @param list<int>|null $allowedItemIds null = no restriction, [] = nothing visible
     * @return list<Copy>
     */
    public function findForItem(string $context, string $itemType, int $itemId, ?array $allowedItemIds = null): array
    {
        if ($allowedItemIds !== null && !in_array($itemId, $allowedItemIds, true)) {
            return [];
        }

        return array_values(
            $this
                ->circulatingQuery($context, $itemType)
                ->andWhere('c.itemId = :itemId')
                ->setParameter('itemId', $itemId)
                ->orderBy('c.donatedAt', SortDirection::Ascending)
                ->getQuery()
                ->getResult(),
        );
    }

    /**
     * @param list<int> $itemIds
     * @return list<Copy>
     */
    public function findForItems(string $context, string $itemType, array $itemIds): array
    {
        if ($itemIds === []) {
            return [];
        }

        return array_values(
            $this
                ->circulatingQuery($context, $itemType)
                ->andWhere('c.itemId IN (:itemIds)')
                ->setParameter('itemIds', $itemIds)
                ->orderBy('c.donatedAt', SortDirection::Ascending)
                ->getQuery()
                ->getResult(),
        );
    }

    /**
     * @param list<int>|null $allowedItemIds
     * @return list<Copy>
     */
    public function findShelf(string $context, string $itemType, ?array $allowedItemIds = null): array
    {
        $qb = $this
            ->createQueryBuilder('c')
            ->leftJoin('c.holder', 'h')
            ->addSelect('h')
            ->leftJoin('c.donatedBy', 'd')
            ->addSelect('d')
            ->where('c.context = :context')
            ->setParameter('context', $context)
            ->andWhere('c.itemType = :itemType')
            ->setParameter('itemType', $itemType)
            ->orderBy('c.donatedAt', SortDirection::Descending);

        if ($allowedItemIds !== null) {
            if ($allowedItemIds === []) {
                return [];
            }
            $qb->andWhere('c.itemId IN (:allowed)')->setParameter('allowed', $allowedItemIds);
        }

        return array_values($qb->getQuery()->getResult());
    }

    /**
     * @return list<Copy>
     */
    public function findAvailableForItem(string $context, string $itemType, int $itemId): array
    {
        return array_values(
            $this
                ->createQueryBuilder('c')
                ->where('c.context = :context')
                ->setParameter('context', $context)
                ->andWhere('c.itemType = :itemType')
                ->setParameter('itemType', $itemType)
                ->andWhere('c.itemId = :itemId')
                ->setParameter('itemId', $itemId)
                ->andWhere('c.status = :status')
                ->setParameter('status', CopyStatus::Available)
                ->orderBy('c.heldSince', SortDirection::Ascending)
                ->getQuery()
                ->getResult(),
        );
    }

    /**
     * @return list<Copy>
     */
    public function findByItem(string $itemType, int $itemId): array
    {
        return array_values($this->findBy(['itemType' => $itemType, 'itemId' => $itemId]));
    }

    /**
     * @return list<Copy>
     */
    public function findAllOrdered(?string $context = null): array
    {
        $qb = $this->createQueryBuilder('c')->orderBy('c.id', SortDirection::Ascending);
        if ($context !== null) {
            $qb->where('c.context = :context')->setParameter('context', $context);
        }

        return array_values($qb->getQuery()->getResult());
    }

    /**
     * @return list<string>
     */
    public function findContexts(): array
    {
        $rows = $this
            ->createQueryBuilder('c')
            ->select('DISTINCT c.context AS context')
            ->orderBy('c.context', SortDirection::Ascending)
            ->getQuery()
            ->getScalarResult();

        $contexts = array_column($rows, 'context');

        return array_map('strval', $contexts);
    }

    /**
     * @return list<string>
     */
    public function findDistinctContexts(string $itemType): array
    {
        $rows = $this
            ->createQueryBuilder('c')
            ->select('DISTINCT c.context AS context')
            ->where('c.itemType = :itemType')
            ->setParameter('itemType', $itemType)
            ->getQuery()
            ->getScalarResult();

        $contexts = array_column($rows, 'context');

        return array_map('strval', $contexts);
    }

    /**
     * @return list<Copy>
     */
    public function findHeldBy(int $userId): array
    {
        return array_values(
            $this
                ->createQueryBuilder('c')
                ->where('c.holder = :userId')
                ->setParameter('userId', $userId)
                ->andWhere('c.status IN (:statuses)')
                ->setParameter('statuses', [CopyStatus::Available, CopyStatus::Held])
                ->getQuery()
                ->getResult(),
        );
    }

    private function circulatingQuery(string $context, string $itemType): QueryBuilder
    {
        return $this
            ->createQueryBuilder('c')
            ->leftJoin('c.holder', 'h')
            ->addSelect('h')
            ->leftJoin('c.donatedBy', 'd')
            ->addSelect('d')
            ->where('c.context = :context')
            ->setParameter('context', $context)
            ->andWhere('c.itemType = :itemType')
            ->setParameter('itemType', $itemType)
            ->andWhere('c.status IN (:statuses)')
            ->setParameter('statuses', [
                CopyStatus::Available,
                CopyStatus::Held,
                CopyStatus::InHandover,
            ]);
    }
}
