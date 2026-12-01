<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\Bylaws;
use Plugin\Association\Entity\Organization;

/**
 * @extends ServiceEntityRepository<Bylaws>
 */
class BylawsRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Bylaws::class);
    }

    /**
     * @return list<Bylaws>
     */
    public function findForOrganization(Organization $organization): array
    {
        return $this->findBy(['organization' => $organization], ['adoptedOn' => 'DESC', 'id' => 'DESC']);
    }

    public function findOneOfOrganization(Organization $organization, int $id): ?Bylaws
    {
        return $this->findOneBy(['organization' => $organization, 'id' => $id]);
    }
}
