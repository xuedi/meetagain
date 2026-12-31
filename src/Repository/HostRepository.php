<?php declare(strict_types=1);

namespace App\Repository;

use App\Entity\Host;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;

/**
 * @extends ServiceEntityRepository<Host>
 */
class HostRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Host::class);
    }

    /**
     * @param array<int>|null $restrictToHostIds
     * @return Host[]
     */
    public function findAllForAdmin(?array $restrictToHostIds = null): array
    {
        if ($restrictToHostIds === []) {
            return [];
        }
        $qb = $this->createQueryBuilder('h');
        if ($restrictToHostIds !== null) {
            $qb->andWhere('h.id IN (:hostIds)')->setParameter('hostIds', $restrictToHostIds);
        }

        return $qb->orderBy('h.name', SortDirection::Ascending)->getQuery()->getResult();
    }

    /**
     * @param array<int>|null $restrictToHostIds
     */
    public function isLinkedToAnotherHost(User $user, ?int $hostId, ?array $restrictToHostIds): bool
    {
        foreach ($this->findBy(['user' => $user]) as $host) {
            if ($host->getId() === $hostId) {
                continue;
            }
            if ($restrictToHostIds === null || in_array($host->getId(), $restrictToHostIds, true)) {
                return true;
            }
        }

        return false;
    }

    public function createQueryBuilderForAdmin(?array $restrictToHostIds = null): \Doctrine\ORM\QueryBuilder
    {
        $qb = $this->createQueryBuilder('h');
        if ($restrictToHostIds === []) {
            $qb->where('1 = 0');
            return $qb->orderBy('h.name', SortDirection::Ascending);
        }
        if ($restrictToHostIds !== null) {
            $qb->where('h.id IN (:hostIds)')->setParameter('hostIds', $restrictToHostIds);
        }

        return $qb->orderBy('h.name', SortDirection::Ascending);
    }
}
