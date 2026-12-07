<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\Assembly;
use Plugin\Association\Entity\AssemblyForm;
use Plugin\Association\Entity\AssemblyState;
use Plugin\Association\Entity\Body;
use Plugin\Association\Entity\Organization;
use SortDirection;

/**
 * @extends ServiceEntityRepository<Assembly>
 */
class AssemblyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Assembly::class);
    }

    /**
     * @return list<Assembly>
     */
    public function findForOrganization(Organization $organization, ?Body $body = null): array
    {
        $criteria = ['organization' => $organization];
        if ($body !== null) {
            $criteria['body'] = $body;
        }

        return $this->findBy($criteria, ['createdAt' => 'DESC', 'id' => 'DESC']);
    }

    public function findOneOfOrganization(Organization $organization, int $id): ?Assembly
    {
        return $this->findOneBy(['organization' => $organization, 'id' => $id]);
    }

    public function findOneForEvent(int $eventId): ?Assembly
    {
        return $this->findOneBy(['event' => $eventId]);
    }

    /**
     * @return list<int>
     */
    public function findEventIds(Organization $organization): array
    {
        $rows = $this
            ->createQueryBuilder('a')
            ->select('IDENTITY(a.event) AS eventId')
            ->where('a.organization = :organization')
            ->andWhere('a.event IS NOT NULL')
            ->setParameter('organization', $organization)
            ->getQuery()
            ->getScalarResult();

        return array_map(static fn(array $row): int => (int) $row['eventId'], $rows);
    }

    public function findNextConvened(Organization $organization, DateTimeImmutable $now, Body $body): ?Assembly
    {
        return $this
            ->createQueryBuilder('a')
            ->innerJoin('a.convocation', 'c')
            ->where('a.organization = :organization')
            ->andWhere('a.state = :convened')
            ->andWhere('a.body = :body')
            ->andWhere('a.form <> :circular')
            ->andWhere('c.meetingStartsAt >= :now')
            ->setParameter('organization', $organization)
            ->setParameter('convened', AssemblyState::Convened)
            ->setParameter('body', $body)
            ->setParameter('circular', AssemblyForm::Circular)
            ->setParameter('now', $now)
            ->orderBy('c.meetingStartsAt', SortDirection::Ascending)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return list<Assembly>
     */
    public function findConvenedForOrganization(Organization $organization, Body $body): array
    {
        return $this
            ->createQueryBuilder('a')
            ->innerJoin('a.convocation', 'c')
            ->addSelect('c')
            ->where('a.organization = :organization')
            ->andWhere('a.body = :body')
            ->setParameter('organization', $organization)
            ->setParameter('body', $body)
            ->orderBy('c.dispatchedAt', SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Assembly>
     */
    public function findOpenCirculars(Organization $organization, Body $body): array
    {
        return $this
            ->createQueryBuilder('a')
            ->innerJoin('a.meeting', 'm')
            ->where('a.organization = :organization')
            ->andWhere('a.body = :body')
            ->andWhere('a.form = :circular')
            ->andWhere('a.state = :convened')
            ->andWhere('m.closedAt IS NULL')
            ->setParameter('organization', $organization)
            ->setParameter('body', $body)
            ->setParameter('circular', AssemblyForm::Circular)
            ->setParameter('convened', AssemblyState::Convened)
            ->orderBy('a.respondBy', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }
}
