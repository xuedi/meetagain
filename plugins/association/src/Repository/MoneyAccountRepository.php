<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\MoneyAccount;
use Plugin\Association\Entity\Organization;

/**
 * @extends ServiceEntityRepository<MoneyAccount>
 */
class MoneyAccountRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MoneyAccount::class);
    }

    /**
     * @return list<MoneyAccount>
     */
    public function findForOrganization(Organization $organization): array
    {
        return $this->findBy(['organization' => $organization], ['position' => 'ASC', 'id' => 'ASC']);
    }

    public function findOneOfOrganization(Organization $organization, int $id): ?MoneyAccount
    {
        return $this->findOneBy(['organization' => $organization, 'id' => $id]);
    }
}
