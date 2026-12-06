<?php declare(strict_types=1);

namespace App\Repository;

use App\Entity\Location;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;

/**
 * @extends ServiceEntityRepository<Location>
 */
class LocationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Location::class);
    }

    /**
     * @param array<int>|null $restrictToLocationIds Optional location ID filter
     * @return array<Location>
     */
    public function findAllForAdmin(?array $restrictToLocationIds = null): array
    {
        if ($restrictToLocationIds === []) {
            return [];
        }

        $qb = $this->createQueryBuilder('l');

        if ($restrictToLocationIds !== null) {
            $qb->andWhere('l.id IN (:locationIds)')->setParameter('locationIds', $restrictToLocationIds);
        }

        return $qb->orderBy('l.name', SortDirection::Ascending)->getQuery()->getResult();
    }

    /**
     * @param array<int>|null $restrictToLocationIds Optional location ID filter
     * @return array<Location>
     */
    public function findWithCoordinatesForAdmin(?array $restrictToLocationIds = null): array
    {
        if ($restrictToLocationIds === []) {
            return [];
        }

        $qb = $this->createQueryBuilder('l')->where('l.latitude IS NOT NULL')->andWhere('l.longitude IS NOT NULL');

        if ($restrictToLocationIds !== null) {
            $qb->andWhere('l.id IN (:locationIds)')->setParameter('locationIds', $restrictToLocationIds);
        }

        return $qb->orderBy('l.name', SortDirection::Ascending)->getQuery()->getResult();
    }

    /**
     * @param array<int>|null $restrictToLocationIds Optional location ID filter
     */
    public function createQueryBuilderForAdmin(?array $restrictToLocationIds = null)
    {
        $qb = $this->createQueryBuilder('l');

        if ($restrictToLocationIds === []) {
            $qb->where('1 = 0');
            return $qb->orderBy('l.name', SortDirection::Ascending);
        }
        if ($restrictToLocationIds !== null) {
            $qb->where('l.id IN (:locationIds)')->setParameter('locationIds', $restrictToLocationIds);
        }

        return $qb->orderBy('l.name', SortDirection::Ascending);
    }

    /**
     * @return list<int> every city id some location names
     */
    public function findCityIds(): array
    {
        $rows = $this->createQueryBuilder('l')->select('DISTINCT l.cityId AS cityId')->where('l.cityId IS NOT NULL')->getQuery()->getArrayResult();

        $cityIds = array_column($rows, 'cityId');

        return array_map(intval(...), $cityIds);
    }
}
