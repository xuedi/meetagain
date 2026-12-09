<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\Collection;
use Plugin\Association\Entity\Organization;
use SortDirection;

/**
 * @extends ServiceEntityRepository<Collection>
 */
class CollectionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Collection::class);
    }

    /**
     * @return list<Collection>
     */
    public function findForOrganization(Organization $organization): array
    {
        return $this->findBy(['organization' => $organization], ['dueOn' => 'DESC', 'id' => 'DESC']);
    }

    public function findOneOfOrganization(Organization $organization, int $id): ?Collection
    {
        return $this->findOneBy(['organization' => $organization, 'id' => $id]);
    }

    /**
     * @return list<Collection>
     */
    public function findDueBetween(Organization $organization, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        /** @var list<Collection> */
        return $this
            ->createQueryBuilder('c')
            ->where('c.organization = :organization')
            ->andWhere('c.dueOn >= :from AND c.dueOn <= :to')
            ->andWhere('c.bookedOn IS NULL')
            ->setParameter('organization', $organization)
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->orderBy('c.dueOn', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }
}
