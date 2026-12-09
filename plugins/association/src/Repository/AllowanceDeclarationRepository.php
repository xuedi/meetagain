<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\AllowanceDeclaration;
use Plugin\Association\Entity\Organization;

/**
 * @extends ServiceEntityRepository<AllowanceDeclaration>
 */
class AllowanceDeclarationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AllowanceDeclaration::class);
    }

    /**
     * @return list<AllowanceDeclaration>
     */
    public function findForOrganization(Organization $organization): array
    {
        return $this->findBy(['organization' => $organization], ['year' => 'DESC', 'id' => 'ASC']);
    }

    public function findOneOfOrganization(Organization $organization, int $id): ?AllowanceDeclaration
    {
        return $this->findOneBy(['organization' => $organization, 'id' => $id]);
    }
}
