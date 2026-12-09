<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\Elector;
use Plugin\Association\Entity\Member;
use SortDirection;

/**
 * @extends ServiceEntityRepository<Elector>
 */
class ElectorRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Elector::class);
    }

    /**
     * @return list<Elector>
     */
    public function findForUser(User $user): array
    {
        return $this
            ->createQueryBuilder('v')
            ->innerJoin('v.member', 'mm')
            ->where('mm.user = :user')
            ->setParameter('user', $user)
            ->orderBy('v.id', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    public function forgetNamesOf(Member $member): void
    {
        $this
            ->createQueryBuilder('v')
            ->update()
            ->set('v.name', ':none')
            ->where('v.member = :member')
            ->setParameter('none', '')
            ->setParameter('member', $member)
            ->getQuery()
            ->execute();
    }
}
