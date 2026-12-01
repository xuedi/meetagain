<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use App\Entity\User;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\Bulletin;
use Plugin\Association\Entity\BulletinKind;
use Plugin\Association\Entity\Organization;
use SortDirection;

/**
 * @extends ServiceEntityRepository<Bulletin>
 */
class BulletinRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Bulletin::class);
    }

    /**
     * @return list<Bulletin>
     */
    public function findForOrganization(Organization $organization): array
    {
        return $this->findBy(['organization' => $organization], ['publishedOn' => 'DESC', 'id' => 'DESC']);
    }

    public function findOneOfOrganization(Organization $organization, int $id): ?Bulletin
    {
        return $this->findOneBy(['organization' => $organization, 'id' => $id]);
    }

    /**
     * @return list<Bulletin>
     */
    public function findPublishedBetween(Organization $organization, DateTimeImmutable $since, DateTimeImmutable $today): array
    {
        return $this
            ->createQueryBuilder('b')
            ->where('b.organization = :organization')
            ->andWhere('b.publishedOn >= :since')
            ->andWhere('b.publishedOn <= :today')
            ->setParameter('organization', $organization)
            ->setParameter('since', $since->setTime(0, 0))
            ->setParameter('today', $today->setTime(0, 0))
            ->orderBy('b.publishedOn', SortDirection::Descending)
            ->addOrderBy('b.id', SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }

    public function findLatestMeetingReport(Organization $organization, DateTimeImmutable $today): ?Bulletin
    {
        return $this
            ->createQueryBuilder('b')
            ->where('b.organization = :organization')
            ->andWhere('b.kind = :kind')
            ->andWhere('b.publishedOn <= :today')
            ->setParameter('organization', $organization)
            ->setParameter('kind', BulletinKind::GeneralMeeting)
            ->setParameter('today', $today->setTime(0, 0))
            ->orderBy('b.heldOn', SortDirection::Descending)
            ->addOrderBy('b.publishedOn', SortDirection::Descending)
            ->addOrderBy('b.id', SortDirection::Descending)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function forgetAuthor(User $user): void
    {
        $this
            ->createQueryBuilder('b')
            ->update()
            ->set('b.createdBy', ':none')
            ->where('b.createdBy = :user')
            ->setParameter('none', null)
            ->setParameter('user', $user)
            ->getQuery()
            ->execute();
    }
}
