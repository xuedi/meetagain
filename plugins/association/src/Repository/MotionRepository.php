<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\Assembly;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Motion;
use Plugin\Association\Entity\MotionState;
use Plugin\Association\Entity\Organization;
use SortDirection;

/**
 * @extends ServiceEntityRepository<Motion>
 */
class MotionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Motion::class);
    }

    /**
     * @return list<Motion>
     */
    public function findForOrganization(Organization $organization): array
    {
        return $this->ofOrganization($organization)->orderBy('m.number', SortDirection::Descending)->getQuery()->getResult();
    }

    public function findOneOfOrganization(Organization $organization, int $id): ?Motion
    {
        return $this->findOneBy(['organization' => $organization, 'id' => $id]);
    }

    /**
     * @return list<Motion>
     */
    public function findForAssembly(Assembly $assembly): array
    {
        return $this->findBy(['assembly' => $assembly], ['number' => 'ASC']);
    }

    /**
     * @return list<Motion>
     */
    public function findForMember(Member $member): array
    {
        return $this->findBy(['member' => $member], ['number' => 'DESC']);
    }

    /**
     * @return list<Motion>
     */
    public function findForUser(User $user): array
    {
        return $this
            ->createQueryBuilder('m')
            ->join('m.member', 'mb')
            ->where('mb.user = :user')
            ->setParameter('user', $user)
            ->orderBy('m.id', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Motion>
     */
    public function findReceivedForScope(?string $scopeId): array
    {
        $qb = $this
            ->createQueryBuilder('m')
            ->select('m, mb')
            ->join('m.member', 'mb')
            ->join('m.organization', 'o')
            ->where('m.state = :received')
            ->setParameter('received', MotionState::Received)
            ->orderBy('m.number', SortDirection::Ascending);
        if ($scopeId === null) {
            $qb->andWhere('o.scopeId IS NULL');
        } else {
            $qb->andWhere('o.scopeId = :scope')->setParameter('scope', $scopeId);
        }

        return $qb->getQuery()->getResult();
    }

    public function countReceivedInInbox(Organization $organization): int
    {
        return (int) $this
            ->ofOrganization($organization)
            ->select('COUNT(m.id)')
            ->andWhere('m.assembly IS NULL')
            ->andWhere('m.state = :received')
            ->setParameter('received', MotionState::Received)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function findHighestNumber(Organization $organization): int
    {
        return (int) $this->ofOrganization($organization)->select('MAX(m.number)')->getQuery()->getSingleScalarResult();
    }

    private function ofOrganization(Organization $organization): QueryBuilder
    {
        return $this->createQueryBuilder('m')->where('m.organization = :organization')->setParameter('organization', $organization);
    }
}
