<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\Invitation;
use Plugin\Association\Entity\Member;

/**
 * @extends ServiceEntityRepository<Invitation>
 */
class InvitationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Invitation::class);
    }

    public function findOneForMember(Member $member): ?Invitation
    {
        return $this->findOneBy(['member' => $member]);
    }

    public function findOneByTokenHash(string $tokenHash): ?Invitation
    {
        return $this->findOneBy(['tokenHash' => $tokenHash]);
    }

    public function deleteExpired(DateTimeImmutable $now): int
    {
        return (int) $this
            ->createQueryBuilder('i')
            ->delete()
            ->where('i.expiresAt <= :now')
            ->setParameter('now', $now)
            ->getQuery()
            ->execute();
    }
}
