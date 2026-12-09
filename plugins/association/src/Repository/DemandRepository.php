<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\Demand;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\Supporter;
use SortDirection;

/**
 * @extends ServiceEntityRepository<Demand>
 */
class DemandRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Demand::class);
    }

    /**
     * @return list<Demand>
     */
    public function findForOrganization(Organization $organization): array
    {
        return $this->findBy(['organization' => $organization], ['startedOn' => 'DESC', 'id' => 'DESC']);
    }

    public function findOneOfOrganization(Organization $organization, int $id): ?Demand
    {
        return $this->findOneBy(['organization' => $organization, 'id' => $id]);
    }

    /**
     * @return list<Demand>
     */
    public function findInScope(?string $scopeId): array
    {
        $qb = $this
            ->createQueryBuilder('d')
            ->innerJoin('d.organization', 'o')
            ->where('d.refusedOn IS NULL')
            ->andWhere('d.withdrawnOn IS NULL')
            ->orderBy('d.startedOn', SortDirection::Ascending);
        if ($scopeId === null) {
            $qb->andWhere('o.scopeId IS NULL');
        } else {
            $qb->andWhere('o.scopeId = :scope')->setParameter('scope', $scopeId);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * @return list<Supporter>
     */
    public function findSupportOf(User $user): array
    {
        return $this
            ->getEntityManager()
            ->createQueryBuilder()
            ->select('s')
            ->from(Supporter::class, 's')
            ->innerJoin('s.member', 'm')
            ->where('m.user = :user')
            ->setParameter('user', $user)
            ->orderBy('s.id', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Demand>
     */
    public function findStartedBy(User $user): array
    {
        return $this
            ->createQueryBuilder('d')
            ->innerJoin('d.initiator', 'm')
            ->where('m.user = :user')
            ->setParameter('user', $user)
            ->orderBy('d.id', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    public function forgetNamesOf(Member $member): void
    {
        $this
            ->getEntityManager()
            ->createQueryBuilder()
            ->update(Supporter::class, 's')
            ->set('s.name', ':blank')
            ->where('s.member = :member')
            ->setParameter('blank', '')
            ->setParameter('member', $member)
            ->getQuery()
            ->execute();
        $this
            ->createQueryBuilder('d')
            ->update()
            ->set('d.initiatorName', ':blank')
            ->where('d.initiator = :member')
            ->setParameter('blank', '')
            ->setParameter('member', $member)
            ->getQuery()
            ->execute();
    }
}
