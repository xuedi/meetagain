<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\Office;
use Plugin\Association\Entity\Organization;

/**
 * @extends ServiceEntityRepository<Office>
 */
class OfficeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Office::class);
    }

    /**
     * @return list<Office>
     */
    public function findForOrganization(Organization $organization): array
    {
        return $this->findBy(['organization' => $organization], ['archived' => 'ASC', 'position' => 'ASC', 'name' => 'ASC']);
    }

    public function findOneOfOrganization(Organization $organization, int $id): ?Office
    {
        return $this->findOneBy(['organization' => $organization, 'id' => $id]);
    }

    public function highestPosition(Organization $organization): int
    {
        return (int) $this
            ->createQueryBuilder('o')
            ->select('MAX(o.position)')
            ->where('o.organization = :organization')
            ->setParameter('organization', $organization)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
