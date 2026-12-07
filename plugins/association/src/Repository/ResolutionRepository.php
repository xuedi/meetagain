<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\Body;
use Plugin\Association\Entity\Motion;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\Resolution;
use Plugin\Association\Entity\ResolutionKind;
use Plugin\Association\Entity\ResolutionOutcome;
use Plugin\Association\Entity\ResolutionState;
use SortDirection;

/**
 * @extends ServiceEntityRepository<Resolution>
 */
class ResolutionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Resolution::class);
    }

    /**
     * @param list<Motion> $motions
     * @return array<int, Resolution> motion id => the last closed substantive resolution on its agenda item
     */
    public function findDecidedForMotions(array $motions): array
    {
        $items = [];
        foreach ($motions as $motion) {
            $item = $motion->getAgendaItem();
            if ($item !== null && $motion->getId() !== null) {
                $items[(int) $item->getId()] = (int) $motion->getId();
            }
        }
        if ($items === []) {
            return [];
        }

        $resolutions = $this
            ->createQueryBuilder('r')
            ->where('r.agendaItem IN (:items)')
            ->andWhere('r.state = :closed')
            ->andWhere('r.kind <> :procedural')
            ->setParameter('items', array_keys($items))
            ->setParameter('closed', ResolutionState::Closed)
            ->setParameter('procedural', ResolutionKind::Procedural)
            ->orderBy('r.position', SortDirection::Ascending)
            ->addOrderBy('r.id', SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        $decided = [];
        foreach ($resolutions as $resolution) {
            $decided[$items[(int) $resolution->getAgendaItem()->getId()]] = $resolution;
        }

        return $decided;
    }

    public function lastRegisterSequence(Organization $organization, int $year, Body $body): int
    {
        return (int) $this
            ->createQueryBuilder('r')
            ->select('MAX(r.registerSequence)')
            ->innerJoin('r.meeting', 'm')
            ->innerJoin('m.assembly', 'a')
            ->where('a.organization = :organization')
            ->andWhere('a.body = :body')
            ->andWhere('r.registerYear = :year')
            ->setParameter('organization', $organization)
            ->setParameter('body', $body)
            ->setParameter('year', $year)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @return list<Resolution>
     */
    public function findRegister(Organization $organization, ?int $year, ?ResolutionKind $kind, ?ResolutionOutcome $outcome, ?Body $body = null): array
    {
        $query = $this
            ->createQueryBuilder('r')
            ->innerJoin('r.meeting', 'm')
            ->innerJoin('m.assembly', 'a')
            ->where('a.organization = :organization')
            ->andWhere('r.registerSequence IS NOT NULL')
            ->setParameter('organization', $organization)
            ->orderBy('r.registerYear', SortDirection::Descending)
            ->addOrderBy('r.registerSequence', SortDirection::Descending);
        if ($year !== null) {
            $query->andWhere('r.registerYear = :year')->setParameter('year', $year);
        }
        if ($kind !== null) {
            $query->andWhere('r.kind = :kind')->setParameter('kind', $kind);
        }
        if ($outcome !== null) {
            $query->andWhere('r.outcome = :outcome')->setParameter('outcome', $outcome);
        }
        if ($body !== null) {
            $query->andWhere('a.body = :body')->setParameter('body', $body);
        }

        return $query->getQuery()->getResult();
    }

    /**
     * @return list<int>
     */
    public function registerYears(Organization $organization): array
    {
        $rows = $this
            ->createQueryBuilder('r')
            ->select('DISTINCT r.registerYear AS year')
            ->innerJoin('r.meeting', 'm')
            ->innerJoin('m.assembly', 'a')
            ->where('a.organization = :organization')
            ->andWhere('r.registerYear IS NOT NULL')
            ->setParameter('organization', $organization)
            ->orderBy('r.registerYear', SortDirection::Descending)
            ->getQuery()
            ->getScalarResult();

        return array_map(static fn(array $row): int => (int) $row['year'], $rows);
    }
}
