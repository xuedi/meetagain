<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\Category;
use Plugin\Association\Entity\Organization;

/**
 * @extends ServiceEntityRepository<Category>
 */
class CategoryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Category::class);
    }

    /**
     * @return list<Category>
     */
    public function findForOrganization(Organization $organization): array
    {
        return $this->findBy(['organization' => $organization], ['position' => 'ASC', 'name' => 'ASC', 'id' => 'ASC']);
    }

    public function findOneOfOrganization(Organization $organization, int $id): ?Category
    {
        return $this->findOneBy(['organization' => $organization, 'id' => $id]);
    }
}
