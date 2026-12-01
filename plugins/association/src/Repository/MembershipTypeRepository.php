<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\MembershipType;
use Plugin\Association\Entity\Organization;

/**
 * @extends ServiceEntityRepository<MembershipType>
 */
class MembershipTypeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MembershipType::class);
    }

    /**
     * @return list<MembershipType>
     */
    public function findForOrganization(Organization $organization): array
    {
        return $this->findBy(['organization' => $organization], ['archived' => 'ASC', 'name' => 'ASC']);
    }

    public function findOneOfOrganization(Organization $organization, int $id): ?MembershipType
    {
        return $this->findOneBy(['organization' => $organization, 'id' => $id]);
    }

    /**
     * @return array<int, int>
     */
    public function countMembersByType(Organization $organization): array
    {
        $rows = $this
            ->getEntityManager()
            ->createQueryBuilder()
            ->select('IDENTITY(m.membershipType) AS type, COUNT(m.id) AS members')
            ->from(Member::class, 'm')
            ->where('m.organization = :organization')
            ->andWhere('m.membershipType IS NOT NULL')
            ->groupBy('m.membershipType')
            ->setParameter('organization', $organization)
            ->getQuery()
            ->getArrayResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row['type']] = (int) $row['members'];
        }

        return $counts;
    }
}
