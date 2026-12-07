<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\Receipt;

/**
 * @extends ServiceEntityRepository<Receipt>
 */
class ReceiptRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Receipt::class);
    }

    /**
     * @return list<Receipt>
     */
    public function findForOrganization(Organization $organization): array
    {
        return $this->findBy(['organization' => $organization], ['year' => 'DESC', 'sequence' => 'DESC']);
    }

    public function findOneOfOrganization(Organization $organization, int $id): ?Receipt
    {
        return $this->findOneBy(['organization' => $organization, 'id' => $id]);
    }

    public function findOneByNumber(Organization $organization, int $year, int $sequence): ?Receipt
    {
        return $this->findOneBy(['organization' => $organization, 'year' => $year, 'sequence' => $sequence]);
    }

    /**
     * @return list<Receipt>
     */
    public function findForMember(Member $member): array
    {
        return $this->findBy(['member' => $member], ['year' => 'DESC', 'sequence' => 'DESC']);
    }

    public function highestSequence(Organization $organization, int $year): int
    {
        return (int) $this
            ->createQueryBuilder('r')
            ->select('MAX(r.sequence)')
            ->where('r.organization = :organization')
            ->andWhere('r.year = :year')
            ->setParameter('organization', $organization)
            ->setParameter('year', $year)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
