<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\CashCount;
use Plugin\Association\Entity\MoneyAccount;
use Plugin\Association\Entity\Organization;
use SortDirection;

/**
 * @extends ServiceEntityRepository<CashCount>
 */
class CashCountRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CashCount::class);
    }

    /**
     * @return list<CashCount>
     */
    public function findForAccount(MoneyAccount $account): array
    {
        return $this->findBy(['account' => $account], ['countedOn' => 'DESC', 'id' => 'DESC']);
    }

    /**
     * @return list<CashCount>
     */
    public function findForOrganization(Organization $organization): array
    {
        /** @var list<CashCount> */
        return $this
            ->createQueryBuilder('c')
            ->join('c.account', 'a')
            ->where('a.organization = :organization')
            ->setParameter('organization', $organization)
            ->orderBy('c.id', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }
}
