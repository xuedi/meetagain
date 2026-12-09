<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\Reserve;

/**
 * @extends ServiceEntityRepository<Reserve>
 */
class ReserveRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Reserve::class);
    }

    /**
     * @return list<Reserve>
     */
    public function findForOrganization(Organization $organization): array
    {
        return $this->findBy(['organization' => $organization], ['kind' => 'ASC', 'name' => 'ASC']);
    }

    public function findOneOfOrganization(Organization $organization, int $id): ?Reserve
    {
        return $this->findOneBy(['organization' => $organization, 'id' => $id]);
    }
}
