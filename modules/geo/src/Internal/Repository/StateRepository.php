<?php declare(strict_types=1);

namespace Module\Geo\Internal\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Module\Geo\Internal\Entity\State;
use Module\Geo\Internal\Entity\StateTranslation;

/**
 * @extends ServiceEntityRepository<State>
 */
class StateRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, State::class);
    }

    /**
     * @return array<string, State> keyed by `ISO2.code`
     */
    public function findAllByCode(): array
    {
        $states = $this->createQueryBuilder('s')->join('s.country', 'co')->addSelect('co')->getQuery()->getResult();
        $byCode = [];
        foreach ($states as $state) {
            $byCode[$state->getCountry()->getIso2() . '.' . $state->getCode()] = $state;
        }

        return $byCode;
    }

    /**
     * @return array<int, int> state id keyed by GeoNames id
     */
    public function findIdsOfCountry(int $countryId): array
    {
        $rows = $this
            ->createQueryBuilder('s')
            ->select('s.id', 's.geonameId')
            ->where('s.country = :country')
            ->setParameter('country', $countryId)
            ->getQuery()
            ->getArrayResult();

        $idsByGeonameId = array_column($rows, 'id', 'geonameId');

        return array_map(intval(...), $idsByGeonameId);
    }

    /**
     * @param list<int> $stateIds
     * @param list<string> $languages
     * @return array<int, array<string, string>> keyed by state id, then language
     */
    public function findTranslatedNames(array $stateIds, array $languages): array
    {
        if ($stateIds === []) {
            return [];
        }

        $rows = $this
            ->getEntityManager()
            ->createQueryBuilder()
            ->select('IDENTITY(t.state) AS parentId', 't.language', 't.name')
            ->from(StateTranslation::class, 't')
            ->where('t.state IN (:ids)')
            ->setParameter('ids', $stateIds)
            ->andWhere('t.language IN (:languages)')
            ->setParameter('languages', $languages)
            ->getQuery()
            ->getArrayResult();

        $names = [];
        foreach ($rows as $row) {
            $names[(int) $row['parentId']][(string) $row['language']] = (string) $row['name'];
        }

        return $names;
    }
}
