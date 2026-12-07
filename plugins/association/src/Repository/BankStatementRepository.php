<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\BankStatement;
use Plugin\Association\Entity\Organization;

/**
 * @extends ServiceEntityRepository<BankStatement>
 */
class BankStatementRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BankStatement::class);
    }

    /**
     * @return list<BankStatement>
     */
    public function findForOrganization(Organization $organization): array
    {
        return $this->findBy(['organization' => $organization], ['importedAt' => 'DESC', 'id' => 'DESC']);
    }

    public function findOneByChecksum(Organization $organization, string $checksum): ?BankStatement
    {
        return $this->findOneBy(['organization' => $organization, 'checksum' => $checksum]);
    }
}
