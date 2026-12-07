<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\Minutes;
use Plugin\Association\Entity\MinutesState;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\Signature;
use Plugin\Association\Entity\SignatureKind;
use SortDirection;

/**
 * @extends ServiceEntityRepository<Minutes>
 */
class MinutesRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Minutes::class);
    }

    /**
     * @return list<Minutes>
     */
    public function findInState(Organization $organization, MinutesState $state): array
    {
        return $this
            ->createQueryBuilder('n')
            ->innerJoin('n.meeting', 'm')
            ->innerJoin('m.assembly', 'a')
            ->where('a.organization = :organization')
            ->andWhere('n.state = :state')
            ->setParameter('organization', $organization)
            ->setParameter('state', $state)
            ->orderBy('m.openedAt', SortDirection::Descending)
            ->addOrderBy('n.version', SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Signature>
     */
    public function findSignaturesOf(User $user): array
    {
        return $this
            ->getEntityManager()
            ->createQueryBuilder()
            ->select('s')
            ->from(Signature::class, 's')
            ->leftJoin('s.member', 'm')
            ->where('m.user = :user')
            ->orWhere('s.account = :user AND s.kind = :online')
            ->setParameter('user', $user)
            ->setParameter('online', SignatureKind::Online)
            ->orderBy('s.recordedAt', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }
}
