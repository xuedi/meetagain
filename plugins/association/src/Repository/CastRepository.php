<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\Cast;
use Plugin\Association\Entity\Elector;
use Plugin\Association\Entity\Meeting;
use Plugin\Association\Entity\Resolution;
use SortDirection;

/**
 * @extends ServiceEntityRepository<Cast>
 */
class CastRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Cast::class);
    }

    public function findOneFor(Resolution $resolution, Elector $voter): ?Cast
    {
        return $this->findOneBy(['resolution' => $resolution, 'voter' => $voter]);
    }

    /**
     * @return list<Cast>
     */
    public function findForMeeting(Meeting $meeting): array
    {
        return $this
            ->createQueryBuilder('c')
            ->innerJoin('c.resolution', 'r')
            ->where('r.meeting = :meeting')
            ->setParameter('meeting', $meeting)
            ->orderBy('c.id', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Cast>
     */
    public function findForUser(User $user): array
    {
        return $this
            ->createQueryBuilder('c')
            ->innerJoin('c.voter', 'v')
            ->innerJoin('v.member', 'mm')
            ->where('mm.user = :user')
            ->setParameter('user', $user)
            ->orderBy('c.id', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }
}
