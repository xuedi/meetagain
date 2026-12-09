<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\ExemptionNotice;
use Plugin\Association\Entity\Organization;

/**
 * @extends ServiceEntityRepository<ExemptionNotice>
 */
class ExemptionNoticeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ExemptionNotice::class);
    }

    /**
     * @return list<ExemptionNotice>
     */
    public function findForOrganization(Organization $organization): array
    {
        return $this->findBy(['organization' => $organization], ['issuedOn' => 'DESC', 'id' => 'DESC']);
    }

    public function findLatest(Organization $organization): ?ExemptionNotice
    {
        return $this->findOneBy(['organization' => $organization], ['issuedOn' => 'DESC', 'id' => 'DESC']);
    }
}
