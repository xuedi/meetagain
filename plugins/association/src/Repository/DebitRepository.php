<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\Charge;
use Plugin\Association\Entity\Debit;
use Plugin\Association\Entity\Organization;
use SortDirection;

/**
 * @extends ServiceEntityRepository<Debit>
 */
class DebitRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Debit::class);
    }

    public function findOneByEndToEndId(Organization $organization, string $endToEndId): ?Debit
    {
        $debit = $this
            ->createQueryBuilder('d')
            ->join('d.collection', 'c')
            ->where('c.organization = :organization')
            ->andWhere('d.endToEndId = :id')
            ->andWhere('c.exportedAt IS NOT NULL')
            ->setParameter('organization', $organization)
            ->setParameter('id', $endToEndId)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $debit instanceof Debit ? $debit : null;
    }

    /**
     * @return list<int> ids of charges in a debit that is neither settled nor returned
     */
    public function findPendingChargeIds(Organization $organization): array
    {
        $rows = $this
            ->createQueryBuilder('d')
            ->select('ch.id')
            ->join('d.collection', 'c')
            ->join('d.charges', 'ch')
            ->where('c.organization = :organization')
            ->andWhere('d.settledOn IS NULL AND d.returnedOn IS NULL')
            ->setParameter('organization', $organization)
            ->getQuery()
            ->getSingleColumnResult();

        return array_map(intval(...), $rows);
    }

    /**
     * @return list<Debit>
     */
    public function findForCharge(Charge $charge): array
    {
        /** @var list<Debit> */
        return $this
            ->createQueryBuilder('d')
            ->join('d.charges', 'ch')
            ->where('ch = :charge')
            ->setParameter('charge', $charge)
            ->orderBy('d.id', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Debit>
     */
    public function findForOrganization(Organization $organization): array
    {
        /** @var list<Debit> */
        return $this
            ->createQueryBuilder('d')
            ->join('d.collection', 'c')
            ->where('c.organization = :organization')
            ->setParameter('organization', $organization)
            ->orderBy('d.id', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }
}
