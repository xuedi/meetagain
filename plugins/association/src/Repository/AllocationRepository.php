<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\Allocation;
use Plugin\Association\Entity\BankEntry;
use Plugin\Association\Entity\Debit;
use Plugin\Association\Entity\Organization;
use SortDirection;

/**
 * @extends ServiceEntityRepository<Allocation>
 */
class AllocationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Allocation::class);
    }

    /**
     * @return list<Allocation>
     */
    public function findForEntry(BankEntry $entry): array
    {
        return $this->findBy(['entry' => $entry], ['id' => 'ASC']);
    }

    /**
     * @return list<Allocation>
     */
    public function findForDebit(Debit $debit): array
    {
        return $this->findBy(['debit' => $debit], ['id' => 'ASC']);
    }

    /**
     * @return list<Allocation>
     */
    public function findForOrganization(Organization $organization): array
    {
        /** @var list<Allocation> */
        return $this
            ->createQueryBuilder('a')
            ->join('a.charge', 'c')
            ->where('c.organization = :organization')
            ->setParameter('organization', $organization)
            ->orderBy('a.id', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }
}
