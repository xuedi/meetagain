<?php declare(strict_types=1);

namespace App\Repository;

use App\Entity\EventItemAssociation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;

/**
 * @extends ServiceEntityRepository<EventItemAssociation>
 */
class EventItemAssociationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, EventItemAssociation::class);
    }

    /**
     * @return EventItemAssociation[]
     */
    public function findByEvent(int $eventId): array
    {
        return $this
            ->createQueryBuilder('a')
            ->where('a.event = :eventId')
            ->setParameter('eventId', $eventId)
            ->orderBy('a.position', SortDirection::Ascending)
            ->addOrderBy('a.createdAt', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /** @return list<int> */
    public function findEventIdsByItem(string $itemType, int $itemId): array
    {
        $rows = $this
            ->createQueryBuilder('a')
            ->select('IDENTITY(a.event) AS eventId')
            ->where('a.itemType = :type')
            ->setParameter('type', $itemType)
            ->andWhere('a.itemId = :id')
            ->setParameter('id', $itemId)
            ->orderBy('a.createdAt', SortDirection::Ascending)
            ->getQuery()
            ->getScalarResult();

        $eventIds = array_column($rows, 'eventId');

        return array_map('intval', $eventIds);
    }

    public function findOneByEventAndItem(int $eventId, string $itemType, int $itemId): ?EventItemAssociation
    {
        return $this->findOneBy(['event' => $eventId, 'itemType' => $itemType, 'itemId' => $itemId]);
    }

    /** @return list<int> event ids carrying this item type, richest first */
    public function findEventIdsByType(string $itemType): array
    {
        $rows = $this
            ->createQueryBuilder('a')
            ->select('IDENTITY(a.event) AS eventId, COUNT(a.id) AS total')
            ->where('a.itemType = :type')
            ->setParameter('type', $itemType)
            ->groupBy('a.event')
            ->orderBy('total', SortDirection::Descending)
            ->getQuery()
            ->getArrayResult();

        return array_values(array_map(static fn(array $row): int => (int) $row['eventId'], $rows));
    }
}
