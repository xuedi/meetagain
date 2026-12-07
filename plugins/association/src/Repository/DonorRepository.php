<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\Donor;
use Plugin\Association\Entity\Organization;

/**
 * @extends ServiceEntityRepository<Donor>
 */
class DonorRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Donor::class);
    }

    /**
     * @return list<Donor>
     */
    public function findForOrganization(Organization $organization): array
    {
        return $this->findBy(['organization' => $organization], ['name' => 'ASC', 'id' => 'ASC']);
    }

    public function findOneOfOrganization(Organization $organization, int $id): ?Donor
    {
        return $this->findOneBy(['organization' => $organization, 'id' => $id]);
    }
}
