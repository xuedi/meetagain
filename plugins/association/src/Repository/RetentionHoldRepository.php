<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\RetentionHold;

/**
 * @extends ServiceEntityRepository<RetentionHold>
 */
class RetentionHoldRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RetentionHold::class);
    }

    /**
     * @return list<RetentionHold>
     */
    public function findForOrganization(Organization $organization): array
    {
        return $this->findBy(['organization' => $organization], ['year' => 'ASC']);
    }

    public function findOneOfOrganization(Organization $organization, int $id): ?RetentionHold
    {
        return $this->findOneBy(['organization' => $organization, 'id' => $id]);
    }
}
