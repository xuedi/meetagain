<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\Candidate;
use Plugin\Association\Entity\Member;

/**
 * @extends ServiceEntityRepository<Candidate>
 */
class CandidateRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Candidate::class);
    }

    public function forgetNamesOf(Member $member): void
    {
        $this
            ->createQueryBuilder('c')
            ->update()
            ->set('c.name', ':none')
            ->where('c.member = :member')
            ->setParameter('none', '')
            ->setParameter('member', $member)
            ->getQuery()
            ->execute();
    }
}
