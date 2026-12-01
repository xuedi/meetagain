<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use App\Entity\User;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Office;
use Plugin\Association\Entity\OfficeAccess;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\RegisterImport;
use Plugin\Association\Entity\Term;
use SortDirection;

/**
 * @extends ServiceEntityRepository<Term>
 */
class TermRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Term::class);
    }

    /**
     * @return list<Term>
     */
    public function findForOrganization(Organization $organization): array
    {
        return $this
            ->withOfficeAndMember($organization)
            ->orderBy('t.startsOn', SortDirection::Ascending)
            ->addOrderBy('t.id', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Term>
     */
    public function findForOffice(Office $office): array
    {
        return $this
            ->withOfficeAndMember($office->getOrganization())
            ->andWhere('t.office = :office')
            ->setParameter('office', $office)
            ->orderBy('t.startsOn', SortDirection::Descending)
            ->addOrderBy('t.id', SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Term>
     */
    public function findForMember(Member $member): array
    {
        return $this
            ->withOfficeAndMember($member->getOrganization())
            ->andWhere('t.member = :member')
            ->setParameter('member', $member)
            ->orderBy('t.startsOn', SortDirection::Descending)
            ->addOrderBy('t.id', SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }

    public function findOneOfOrganization(Organization $organization, int $id): ?Term
    {
        return $this->withOfficeAndMember($organization)->andWhere('t.id = :id')->setParameter('id', $id)->getQuery()->getOneOrNullResult();
    }

    /**
     * @return list<Term>
     */
    public function findOpenForUser(Organization $organization, User $user, DateTimeImmutable $today): array
    {
        return $this->open($organization, $today)->andWhere('m.user = :user')->setParameter('user', $user)->getQuery()->getResult();
    }

    /**
     * @return list<Term>
     */
    public function findOpenWithAccount(Organization $organization, OfficeAccess $access, DateTimeImmutable $today): array
    {
        return $this
            ->open($organization, $today)
            ->andWhere('m.user IS NOT NULL')
            ->andWhere('o.access = :access')
            ->setParameter('access', $access)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return array<int, int>
     */
    public function countByOffice(Organization $organization): array
    {
        $rows = $this
            ->createQueryBuilder('t')
            ->select('IDENTITY(t.office) AS office, COUNT(t.id) AS terms')
            ->join('t.office', 'o')
            ->where('o.organization = :organization')
            ->groupBy('t.office')
            ->setParameter('organization', $organization)
            ->getQuery()
            ->getArrayResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row['office']] = (int) $row['terms'];
        }

        return $counts;
    }

    private function open(Organization $organization, DateTimeImmutable $today): QueryBuilder
    {
        return $this
            ->withOfficeAndMember($organization)
            ->andWhere('o.archived = false')
            ->andWhere('t.startsOn <= :today')
            ->andWhere('t.endedOn IS NULL OR t.endedOn >= :today')
            ->andWhere('m.exitOn IS NULL OR m.exitOn >= :today')
            ->setParameter('today', $today->setTime(0, 0));
    }

    private function withOfficeAndMember(Organization $organization): QueryBuilder
    {
        return $this
            ->createQueryBuilder('t')
            ->select('t, o, m')
            ->join('t.office', 'o')
            ->join('t.member', 'm')
            ->where('o.organization = :organization')
            ->setParameter('organization', $organization);
    }

    public function findMemberNumberInImport(RegisterImport $import): ?int
    {
        $numbers = $this
            ->createQueryBuilder('t')
            ->select('m.memberNumber')
            ->join('t.member', 'm')
            ->where('m.registerImport = :import')
            ->setParameter('import', $import)
            ->orderBy('m.memberNumber', SortDirection::Ascending)
            ->setMaxResults(1)
            ->getQuery()
            ->getSingleColumnResult();

        return $numbers === [] ? null : (int) $numbers[0];
    }
}
