<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use App\Entity\User;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\Claim;
use Plugin\Association\Entity\ClaimState;
use Plugin\Association\Entity\Organization;
use SortDirection;

/**
 * @extends ServiceEntityRepository<Claim>
 */
class ClaimRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Claim::class);
    }

    public function findOneForUser(Organization $organization, User $user): ?Claim
    {
        return $this->findOneBy(['organization' => $organization, 'user' => $user]);
    }

    /**
     * @return list<Claim>
     */
    public function findUnexpired(Organization $organization, DateTimeImmutable $now): array
    {
        return $this->unexpired($now)->andWhere('c.organization = :organization')->setParameter('organization', $organization)->getQuery()->getResult();
    }

    public function findOneUnexpired(Organization $organization, int $id, DateTimeImmutable $now): ?Claim
    {
        return $this
            ->unexpired($now)
            ->andWhere('c.organization = :organization')
            ->andWhere('c.id = :id')
            ->setParameter('organization', $organization)
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return list<Claim>
     */
    public function findOpenForScope(?string $scopeId, DateTimeImmutable $now): array
    {
        $qb = $this->unexpired($now)->join('c.organization', 'o')->andWhere('c.state = :open')->setParameter('open', ClaimState::Open);
        if ($scopeId === null) {
            $qb->andWhere('o.scopeId IS NULL');
        } else {
            $qb->andWhere('o.scopeId = :scope')->setParameter('scope', $scopeId);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * @return list<Claim>
     */
    public function findForUser(User $user): array
    {
        return $this->findBy(['user' => $user], ['id' => 'ASC']);
    }

    public function deleteForUser(User $user): int
    {
        return (int) $this
            ->createQueryBuilder('c')
            ->delete()
            ->where('c.user = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->execute();
    }

    public function deleteExpired(DateTimeImmutable $now): int
    {
        return (int) $this
            ->createQueryBuilder('c')
            ->delete()
            ->where('c.expiresAt <= :now')
            ->setParameter('now', $now)
            ->getQuery()
            ->execute();
    }

    private function unexpired(DateTimeImmutable $now): QueryBuilder
    {
        return $this
            ->createQueryBuilder('c')
            ->select('c, u')
            ->join('c.user', 'u')
            ->where('c.expiresAt > :now')
            ->setParameter('now', $now)
            ->orderBy('c.state', SortDirection::Descending)
            ->addOrderBy('c.createdAt', SortDirection::Ascending);
    }
}
