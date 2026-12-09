<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\BooksExport;
use Plugin\Association\Entity\Organization;

/**
 * @extends ServiceEntityRepository<BooksExport>
 */
class BooksExportRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BooksExport::class);
    }

    /**
     * @return list<BooksExport>
     */
    public function findForOrganization(Organization $organization): array
    {
        return $this->findBy(['organization' => $organization], ['exportedAt' => 'DESC']);
    }

    public function findOneOfOrganization(Organization $organization, int $id): ?BooksExport
    {
        return $this->findOneBy(['organization' => $organization, 'id' => $id]);
    }
}
