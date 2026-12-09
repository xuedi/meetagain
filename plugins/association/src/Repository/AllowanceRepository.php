<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\Allowance;
use Plugin\Association\Entity\Organization;

/**
 * @extends ServiceEntityRepository<Allowance>
 */
class AllowanceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Allowance::class);
    }

    /**
     * @return list<Allowance>
     */
    public function findForOrganization(Organization $organization): array
    {
        return $this->findBy(['organization' => $organization], ['paidOn' => 'DESC', 'id' => 'DESC']);
    }

    public function findOneOfOrganization(Organization $organization, int $id): ?Allowance
    {
        return $this->findOneBy(['organization' => $organization, 'id' => $id]);
    }
}
