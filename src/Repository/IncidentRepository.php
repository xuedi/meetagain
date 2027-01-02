<?php declare(strict_types=1);

namespace App\Repository;

use App\Entity\Incident;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;

/**
 * @extends ServiceEntityRepository<Incident>
 */
class IncidentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Incident::class);
    }

    /**
     * @return list<Incident>
     */
    public function findRecent(int $limit = 200, ?DateTimeImmutable $since = null): array
    {
        $qb = $this->createQueryBuilder('i')->orderBy('i.endedAt', SortDirection::Descending)->setMaxResults($limit);

        if ($since !== null) {
            $qb->where('i.endedAt >= :since')->setParameter('since', $since);
        }

        return array_values($qb->getQuery()->getResult());
    }

    /**
     * @return list<Incident>
     */
    public function getRecent(int $limit = 200, ?DateTimeImmutable $since = null): array
    {
        return $this->findRecent($limit, $since);
    }

    /**
     * @return list<string>
     */
    public function findSessionIdsByIp(string $ip, DateTimeImmutable $since): array
    {
        $sessionIds = $this
            ->createQueryBuilder('i')
            ->select('DISTINCT i.sessionId')
            ->where('i.ip = :ip')
            ->andWhere('i.endedAt >= :since')
            ->andWhere("i.sessionId <> ''")
            ->setParameter('ip', $ip)
            ->setParameter('since', $since)
            ->getQuery()
            ->getSingleColumnResult();

        return array_values(array_map(strval(...), $sessionIds));
    }

    public function deleteEndedBefore(DateTimeImmutable $cutoff): int
    {
        return (int) $this
            ->createQueryBuilder('i')
            ->delete()
            ->where('i.endedAt < :cutoff')
            ->setParameter('cutoff', $cutoff)
            ->getQuery()
            ->execute();
    }

    public function countAll(): int
    {
        return (int) $this->createQueryBuilder('i')->select('COUNT(i.id)')->getQuery()->getSingleScalarResult();
    }

    public function countSince(DateTimeImmutable $since): int
    {
        return (int) $this
            ->createQueryBuilder('i')
            ->select('COUNT(i.id)')
            ->where('i.endedAt >= :since')
            ->setParameter('since', $since)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countSinceByTriggeredBy(DateTimeImmutable $since, string $triggeredBy): int
    {
        return (int) $this
            ->createQueryBuilder('i')
            ->select('COUNT(i.id)')
            ->where('i.endedAt >= :since')
            ->andWhere('i.triggeredBy = :triggeredBy')
            ->setParameter('since', $since)
            ->setParameter('triggeredBy', $triggeredBy)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
