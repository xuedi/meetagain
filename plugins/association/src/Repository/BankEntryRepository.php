<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\BankEntry;
use Plugin\Association\Entity\Organization;
use SortDirection;

/**
 * @extends ServiceEntityRepository<BankEntry>
 */
class BankEntryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BankEntry::class);
    }

    /**
     * @return list<BankEntry>
     */
    public function findForOrganization(Organization $organization): array
    {
        return $this->findBy(['organization' => $organization], ['bookedOn' => 'DESC', 'id' => 'DESC']);
    }

    public function findOneOfOrganization(Organization $organization, int $id): ?BankEntry
    {
        return $this->findOneBy(['organization' => $organization, 'id' => $id]);
    }

    /**
     * @return list<BankEntry>
     */
    public function findUnassigned(Organization $organization): array
    {
        /** @var list<BankEntry> */
        return $this
            ->createQueryBuilder('e')
            ->where('e.organization = :organization')
            ->andWhere('e.assignment IS NULL')
            ->andWhere('e.amount > 0')
            ->setParameter('organization', $organization)
            ->orderBy('e.bookedOn', SortDirection::Ascending)
            ->addOrderBy('e.id', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    public function countUnassigned(Organization $organization): int
    {
        return (int) $this
            ->createQueryBuilder('e')
            ->select('COUNT(e.id)')
            ->where('e.organization = :organization')
            ->andWhere('e.assignment IS NULL')
            ->andWhere('e.amount > 0')
            ->setParameter('organization', $organization)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @param list<string> $fingerprints
     * @return list<string>
     */
    public function findKnownFingerprints(Organization $organization, array $fingerprints): array
    {
        if ($fingerprints === [] || $organization->getId() === null) {
            return [];
        }

        $rows = $this
            ->createQueryBuilder('e')
            ->select('e.fingerprint')
            ->where('e.organization = :organization')
            ->andWhere('e.fingerprint IN (:fingerprints)')
            ->setParameter('organization', $organization)
            ->setParameter('fingerprints', $fingerprints)
            ->getQuery()
            ->getSingleColumnResult();

        return array_map(strval(...), $rows);
    }

    /**
     * @return list<BankEntry>
     */
    public function findWithCounterpartyIban(): array
    {
        /** @var list<BankEntry> */
        return $this->createQueryBuilder('e')->where('e.counterpartyIban IS NOT NULL')->getQuery()->getResult();
    }

    public function countWithCounterpartyIban(): int
    {
        return (int) $this->createQueryBuilder('e')->select('COUNT(e.id)')->where('e.counterpartyIban IS NOT NULL')->getQuery()->getSingleScalarResult();
    }
}
