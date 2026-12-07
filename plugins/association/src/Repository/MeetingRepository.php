<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\Meeting;
use Plugin\Association\Entity\Organization;
use SortDirection;

/**
 * @extends ServiceEntityRepository<Meeting>
 */
class MeetingRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Meeting::class);
    }

    public function findOpen(Organization $organization, DateTimeImmutable $dayStart): ?Meeting
    {
        return $this
            ->createQueryBuilder('m')
            ->innerJoin('m.assembly', 'a')
            ->where('a.organization = :organization')
            ->andWhere('m.closedAt IS NULL')
            ->andWhere('m.openedAt >= :dayStart')
            ->setParameter('organization', $organization)
            ->setParameter('dayStart', $dayStart)
            ->orderBy('m.openedAt', SortDirection::Descending)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findLatestClosed(Organization $organization): ?Meeting
    {
        return $this
            ->createQueryBuilder('m')
            ->innerJoin('m.assembly', 'a')
            ->where('a.organization = :organization')
            ->andWhere('m.closedAt IS NOT NULL')
            ->setParameter('organization', $organization)
            ->orderBy('m.openedAt', SortDirection::Descending)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return list<Meeting>
     */
    public function findForOrganization(Organization $organization): array
    {
        return $this
            ->createQueryBuilder('m')
            ->innerJoin('m.assembly', 'a')
            ->where('a.organization = :organization')
            ->setParameter('organization', $organization)
            ->orderBy('m.id', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }
}
