<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\Motion;
use Plugin\Association\Entity\Resolution;
use Plugin\Association\Entity\ResolutionKind;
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
}
