<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\PrivacyNotice;

/**
 * @extends ServiceEntityRepository<PrivacyNotice>
 */
class PrivacyNoticeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PrivacyNotice::class);
    }

    /**
     * @return list<PrivacyNotice>
     */
    public function findForOrganization(Organization $organization): array
    {
        return $this->findBy(['organization' => $organization], ['version' => 'DESC']);
    }

    public function findLatest(Organization $organization): ?PrivacyNotice
    {
        return $this->findOneBy(['organization' => $organization], ['version' => 'DESC']);
    }

    public function findOneByVersion(Organization $organization, int $version): ?PrivacyNotice
    {
        return $this->findOneBy(['organization' => $organization, 'version' => $version]);
    }

    public function highestVersion(Organization $organization): int
    {
        return (int) $this
            ->createQueryBuilder('n')
            ->select('MAX(n.version)')
            ->where('n.organization = :organization')
            ->setParameter('organization', $organization)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
