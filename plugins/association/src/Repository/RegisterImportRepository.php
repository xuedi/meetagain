<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\RegisterImport;
use SortDirection;

/**
 * @extends ServiceEntityRepository<RegisterImport>
 */
class RegisterImportRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RegisterImport::class);
    }

    /**
     * @return list<RegisterImport>
     */
    public function findForOrganization(Organization $organization): array
    {
        return $this
            ->createQueryBuilder('i')
            ->where('i.organization = :organization')
            ->setParameter('organization', $organization)
            ->orderBy('i.importedAt', SortDirection::Descending)
            ->addOrderBy('i.id', SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }

    public function findOneOfOrganization(Organization $organization, int $id): ?RegisterImport
    {
        return $this->findOneBy(['organization' => $organization, 'id' => $id]);
    }
}
