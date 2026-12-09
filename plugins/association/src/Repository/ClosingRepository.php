<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\Closing;
use Plugin\Association\Entity\Organization;

/**
 * @extends ServiceEntityRepository<Closing>
 */
class ClosingRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Closing::class);
    }

    /**
     * @return list<Closing>
     */
    public function findForOrganization(Organization $organization): array
    {
        return $this->findBy(['organization' => $organization], ['closedThrough' => 'ASC']);
    }

    public function findOneOfOrganization(Organization $organization, int $id): ?Closing
    {
        return $this->findOneBy(['organization' => $organization, 'id' => $id]);
    }
}
