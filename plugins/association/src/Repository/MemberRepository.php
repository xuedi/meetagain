<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use App\Entity\User;
use App\Enum\UserStatus;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\RegisterImport;
use SortDirection;

/**
 * @extends ServiceEntityRepository<Member>
 */
class MemberRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Member::class);
    }

    /**
     * @return list<Member>
     */
    public function findCurrent(Organization $organization, DateTimeImmutable $today): array
    {
        $qb = $this->register($organization);
        $qb->andWhere('m.exitOn IS NULL OR m.exitOn >= :today')->setParameter('today', $today->setTime(0, 0));

        return $qb->getQuery()->getResult();
    }

    public function countCurrent(Organization $organization, DateTimeImmutable $today): int
    {
        return (int) $this
            ->createQueryBuilder('m')
            ->select('COUNT(m.id)')
            ->where('m.organization = :organization')
            ->andWhere('m.exitOn IS NULL OR m.exitOn >= :today')
            ->setParameter('organization', $organization)
            ->setParameter('today', $today->setTime(0, 0))
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @return list<Member>
     */
    public function findFormer(Organization $organization, DateTimeImmutable $today): array
    {
        $qb = $this->register($organization);
        $qb->andWhere('m.exitOn < :today')->setParameter('today', $today->setTime(0, 0));

        return $qb->getQuery()->getResult();
    }

    /**
     * @return list<Member>
     */
    public function findUnpseudonymisedExitedBefore(Organization $organization, DateTimeImmutable $exitBefore): array
    {
        $qb = $this->register($organization);
        $qb->andWhere('m.exitOn < :exitBefore')->andWhere('m.pseudonymisedOn IS NULL')->setParameter('exitBefore', $exitBefore->setTime(0, 0));

        return $qb->getQuery()->getResult();
    }

    public function countCurrentWithoutNotice(Organization $organization, DateTimeImmutable $today): int
    {
        return (int) $this
            ->createQueryBuilder('m')
            ->select('COUNT(m.id)')
            ->where('m.organization = :organization')
            ->andWhere('m.exitOn IS NULL OR m.exitOn >= :today')
            ->andWhere('m.privacyNoticeGivenOn IS NULL')
            ->setParameter('organization', $organization)
            ->setParameter('today', $today->setTime(0, 0))
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @return list<Member>
     */
    public function findForOrganization(Organization $organization): array
    {
        return $this->findBy(['organization' => $organization], ['memberNumber' => 'ASC']);
    }

    /**
     * @return list<Member>
     */
    public function findForUser(User $user): array
    {
        return $this->findBy(['user' => $user], ['id' => 'ASC']);
    }

    public function findOneForUser(Organization $organization, User $user): ?Member
    {
        return $this->findOneBy(['organization' => $organization, 'user' => $user]);
    }

    /**
     * @return list<Member>
     */
    public function findUnlinkedCurrent(Organization $organization, DateTimeImmutable $today): array
    {
        $qb = $this->register($organization);
        $qb->andWhere('m.user IS NULL')->andWhere('m.exitOn IS NULL OR m.exitOn >= :today')->setParameter('today', $today->setTime(0, 0));

        return $qb->getQuery()->getResult();
    }

    public function findOneOfOrganization(Organization $organization, int $id): ?Member
    {
        return $this->findOneBy(['organization' => $organization, 'id' => $id]);
    }

    public function findOneByNumber(Organization $organization, int $number): ?Member
    {
        return $this->findOneBy(['organization' => $organization, 'memberNumber' => $number]);
    }

    public function highestNumber(Organization $organization): int
    {
        return (int) $this
            ->createQueryBuilder('m')
            ->select('MAX(m.memberNumber)')
            ->where('m.organization = :organization')
            ->setParameter('organization', $organization)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @return list<Member>
     */
    public function findPayees(Member $payer): array
    {
        return $this->findBy(['payer' => $payer], ['memberNumber' => 'ASC']);
    }

    /**
     * @return list<int>
     */
    public function findLinkedUserIds(Organization $organization): array
    {
        $rows = $this
            ->createQueryBuilder('m')
            ->select('IDENTITY(m.user) AS user')
            ->where('m.organization = :organization')
            ->andWhere('m.user IS NOT NULL')
            ->setParameter('organization', $organization)
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn(array $row): int => (int) $row['user'], $rows);
    }

    /**
     * @param array<int>|null $restrictTo
     * @param array<int> $exclude
     * @return list<User>
     */
    public function findLinkCandidates(?array $restrictTo, array $exclude, string $search, int $limit): array
    {
        if ($restrictTo === [] || trim($search) === '') {
            return [];
        }

        $qb = $this
            ->getEntityManager()
            ->createQueryBuilder()
            ->select('u')
            ->from(User::class, 'u')
            ->where('u.status = :status')
            ->andWhere('u.id <> 1')
            ->andWhere('u.name LIKE :search')
            ->setParameter('status', UserStatus::Active)
            ->setParameter('search', '%' . addcslashes(trim($search), '%_\\') . '%')
            ->orderBy('u.name', SortDirection::Ascending)
            ->setMaxResults($limit);
        if ($restrictTo !== null) {
            $qb->andWhere('u.id IN (:restrictTo)')->setParameter('restrictTo', $restrictTo);
        }
        if ($exclude !== []) {
            $qb->andWhere('u.id NOT IN (:exclude)')->setParameter('exclude', $exclude);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * @param array<int>|null $restrictTo
     * @param array<int> $exclude
     * @param list<string> $names
     * @return list<User>
     */
    public function findSuggestedAccounts(?array $restrictTo, array $exclude, string $email, array $names, int $limit): array
    {
        if ($restrictTo === [] || $email === '' && $names === []) {
            return [];
        }

        $qb = $this
            ->getEntityManager()
            ->createQueryBuilder()
            ->select('u')
            ->from(User::class, 'u')
            ->where('u.status = :status')
            ->andWhere('u.id <> 1')
            ->setParameter('status', UserStatus::Active)
            ->orderBy('u.name', SortDirection::Ascending)
            ->setMaxResults($limit);
        $matches = $qb->expr()->orX();
        if ($email !== '') {
            $matches->add('LOWER(u.email) = :email');
            $qb->setParameter('email', $email);
        }
        foreach ($names as $index => $name) {
            $matches->add(sprintf('u.name LIKE :name%d', $index));
            $qb->setParameter('name' . $index, '%' . addcslashes($name, '%_\\') . '%');
        }
        $qb->andWhere($matches);
        if ($restrictTo !== null) {
            $qb->andWhere('u.id IN (:restrictTo)')->setParameter('restrictTo', $restrictTo);
        }
        if ($exclude !== []) {
            $qb->andWhere('u.id NOT IN (:exclude)')->setParameter('exclude', $exclude);
        }

        return $qb->getQuery()->getResult();
    }

    private function register(Organization $organization): QueryBuilder
    {
        return $this
            ->createQueryBuilder('m')
            ->select('m, t, p')
            ->leftJoin('m.membershipType', 't')
            ->leftJoin('m.payer', 'p')
            ->where('m.organization = :organization')
            ->setParameter('organization', $organization)
            ->orderBy('m.memberNumber', SortDirection::Ascending);
    }

    /**
     * @return list<Member>
     */
    public function findForImport(RegisterImport $import): array
    {
        return $this->findBy(['registerImport' => $import], ['memberNumber' => 'ASC']);
    }

    public function findLinkedNumberInImport(RegisterImport $import): ?int
    {
        $numbers = $this
            ->createQueryBuilder('m')
            ->select('m.memberNumber')
            ->where('m.registerImport = :import')
            ->andWhere('m.user IS NOT NULL')
            ->setParameter('import', $import)
            ->orderBy('m.memberNumber', SortDirection::Ascending)
            ->setMaxResults(1)
            ->getQuery()
            ->getSingleColumnResult();

        return $numbers === [] ? null : (int) $numbers[0];
    }

    public function findPayeeNumberOutsideImport(RegisterImport $import): ?int
    {
        $numbers = $this
            ->createQueryBuilder('m')
            ->select('m.memberNumber')
            ->join('m.payer', 'p')
            ->where('p.registerImport = :import')
            ->andWhere('m.registerImport IS NULL OR m.registerImport <> :import')
            ->setParameter('import', $import)
            ->orderBy('m.memberNumber', SortDirection::Ascending)
            ->setMaxResults(1)
            ->getQuery()
            ->getSingleColumnResult();

        return $numbers === [] ? null : (int) $numbers[0];
    }

    /**
     * @return list<Member>
     */
    public function findWithBirthDate(?Organization $organization = null): array
    {
        $query = $this->createQueryBuilder('m')->where('m.birthDate IS NOT NULL')->orderBy('m.id', SortDirection::Ascending);
        if ($organization !== null) {
            $query->andWhere('m.organization = :organization')->setParameter('organization', $organization);
        }

        /** @var list<Member> */
        return $query->getQuery()->getResult();
    }

    public function countWithBirthDate(): int
    {
        return (int) $this->createQueryBuilder('m')->select('COUNT(m.id)')->where('m.birthDate IS NOT NULL')->getQuery()->getSingleScalarResult();
    }
}
