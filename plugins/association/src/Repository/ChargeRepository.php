<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\Charge;
use Plugin\Association\Entity\ChargeKind;
use Plugin\Association\Entity\DuesRun;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\RegisterImport;
use SortDirection;

/**
 * @extends ServiceEntityRepository<Charge>
 */
class ChargeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Charge::class);
    }

    /**
     * @return list<Charge>
     */
    public function findForOrganization(Organization $organization): array
    {
        /** @var list<Charge> */
        return $this
            ->withAllocations()
            ->where('c.organization = :organization')
            ->setParameter('organization', $organization)
            ->orderBy('c.dueOn', SortDirection::Descending)
            ->addOrderBy('c.id', SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }

    public function findOneOfOrganization(Organization $organization, int $id): ?Charge
    {
        return $this->findOneBy(['organization' => $organization, 'id' => $id]);
    }

    /**
     * @param list<int> $ids
     * @return list<Charge>
     */
    public function findManyOfOrganization(Organization $organization, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        /** @var list<Charge> */
        return $this
            ->withAllocations()
            ->where('c.organization = :organization')
            ->andWhere('c.id IN (:ids)')
            ->setParameter('organization', $organization)
            ->setParameter('ids', $ids)
            ->orderBy('c.dueOn', SortDirection::Ascending)
            ->addOrderBy('c.id', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    public function findOneByReference(Organization $organization, string $reference): ?Charge
    {
        return $this->findOneBy(['organization' => $organization, 'reference' => $reference]);
    }

    /**
     * @return list<Charge>
     */
    public function findForPayer(Member $payer): array
    {
        /** @var list<Charge> */
        return $this
            ->withAllocations()
            ->where('c.payer = :payer')
            ->setParameter('payer', $payer)
            ->orderBy('c.dueOn', SortDirection::Ascending)
            ->addOrderBy('c.id', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Charge>
     */
    public function findForMember(Member $member): array
    {
        /** @var list<Charge> */
        return $this
            ->withAllocations()
            ->where('c.member = :member OR c.payer = :member')
            ->setParameter('member', $member)
            ->orderBy('c.dueOn', SortDirection::Descending)
            ->addOrderBy('c.id', SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Charge>
     */
    public function findForRun(DuesRun $run): array
    {
        /** @var list<Charge> */
        return $this
            ->withAllocations()
            ->where('c.run = :run')
            ->setParameter('run', $run)
            ->orderBy('c.id', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Charge>
     */
    public function findCreditsFor(Organization $organization): array
    {
        return $this->findBy(['organization' => $organization, 'kind' => ChargeKind::Credit]);
    }

    public function hasAdmission(Member $member): bool
    {
        return $this->count(['member' => $member, 'kind' => ChargeKind::Admission]) > 0;
    }

    public function referenceExists(Organization $organization, string $reference): bool
    {
        return $this->count(['organization' => $organization, 'reference' => $reference]) > 0;
    }

    public function countForPayer(Member $member): int
    {
        return (int) $this
            ->createQueryBuilder('c')
            ->select('COUNT(c.id)')
            ->where('c.payer = :member OR c.member = :member')
            ->setParameter('member', $member)
            ->getQuery()
            ->getSingleScalarResult();
    }

    private function withAllocations(): QueryBuilder
    {
        return $this->createQueryBuilder('c')->addSelect('a', 'm', 'p')->leftJoin('c.allocations', 'a')->join('c.member', 'm')->join('c.payer', 'p');
    }

    public function findMemberNumberInImport(RegisterImport $import): ?int
    {
        $numbers = $this
            ->createQueryBuilder('c')
            ->select('m.memberNumber')
            ->join('c.member', 'm')
            ->join('c.payer', 'p')
            ->where('m.registerImport = :import OR p.registerImport = :import')
            ->setParameter('import', $import)
            ->orderBy('m.memberNumber', SortDirection::Ascending)
            ->setMaxResults(1)
            ->getQuery()
            ->getSingleColumnResult();

        return $numbers === [] ? null : (int) $numbers[0];
    }
}
