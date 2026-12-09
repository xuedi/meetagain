<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\Reserve;
use Plugin\Association\Entity\ReserveMovement;
use SortDirection;

/**
 * @extends ServiceEntityRepository<ReserveMovement>
 */
class ReserveMovementRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ReserveMovement::class);
    }

    /**
     * @return list<ReserveMovement>
     */
    public function findForReserve(Reserve $reserve): array
    {
        return $this->findBy(['reserve' => $reserve], ['fiscalYearStart' => 'ASC', 'id' => 'ASC']);
    }

    /**
     * @return list<ReserveMovement>
     */
    public function findForOrganization(Organization $organization): array
    {
        /** @var list<ReserveMovement> */
        return $this
            ->createQueryBuilder('m')
            ->join('m.reserve', 'r')
            ->where('r.organization = :organization')
            ->setParameter('organization', $organization)
            ->orderBy('m.fiscalYearStart', SortDirection::Ascending)
            ->addOrderBy('m.id', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }
}
