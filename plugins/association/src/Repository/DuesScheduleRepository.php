<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\DuesSchedule;
use Plugin\Association\Entity\Organization;
use SortDirection;

/**
 * @extends ServiceEntityRepository<DuesSchedule>
 */
class DuesScheduleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DuesSchedule::class);
    }

    /**
     * @return list<DuesSchedule>
     */
    public function findForOrganization(Organization $organization): array
    {
        return $this->findBy(['organization' => $organization], ['validFrom' => 'DESC', 'id' => 'DESC']);
    }

    public function findOneOfOrganization(Organization $organization, int $id): ?DuesSchedule
    {
        return $this->findOneBy(['organization' => $organization, 'id' => $id]);
    }

    public function findInForceOn(Organization $organization, DateTimeImmutable $day): ?DuesSchedule
    {
        $schedule = $this
            ->createQueryBuilder('s')
            ->where('s.organization = :organization')
            ->andWhere('s.validFrom <= :day')
            ->setParameter('organization', $organization)
            ->setParameter('day', $day->setTime(0, 0))
            ->orderBy('s.validFrom', SortDirection::Descending)
            ->addOrderBy('s.id', SortDirection::Descending)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $schedule instanceof DuesSchedule ? $schedule : null;
    }
}
