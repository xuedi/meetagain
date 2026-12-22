<?php declare(strict_types=1);

namespace Module\Acknowledgement\Internal\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Module\Acknowledgement\Contract\Outcome;
use Module\Acknowledgement\Internal\Entity\Page;
use Module\Acknowledgement\Internal\Entity\Record;
use Module\Acknowledgement\Internal\Entity\Version;
use SortDirection;

/** @extends ServiceEntityRepository<Record> */
class RecordRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Record::class);
    }

    public function findFor(Version $version, int $userId): ?Record
    {
        return $this->findOneBy(['version' => $version, 'userId' => $userId]);
    }

    /**
     * @return list<Record> oldest first
     */
    public function findForVersion(Version $version): array
    {
        return array_values($this->findBy(['version' => $version], ['recordedAt' => 'ASC', 'id' => 'ASC']));
    }

    /**
     * @return list<Record> newest version first
     */
    public function findForMember(Page $page, int $userId): array
    {
        return $this
            ->createQueryBuilder('r')
            ->addSelect('v')
            ->join('r.version', 'v')
            ->where('v.page = :page')
            ->andWhere('r.userId = :userId')
            ->setParameter('page', $page)
            ->setParameter('userId', $userId)
            ->orderBy('v.number', SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }

    /**
     * @param  list<int>|null $among
     * @return list<array{userId: int, versionId: int, locale: string, localeChecksum: string, outcome: Outcome}>
     */
    public function findAnswers(Page $page, ?array $among): array
    {
        $qb = $this
            ->createQueryBuilder('r')
            ->select('r.userId', 'v.id AS versionId', 'r.locale', 'r.localeChecksum', 'r.outcome')
            ->join('r.version', 'v')
            ->where('v.page = :page')
            ->setParameter('page', $page);
        if ($among !== null) {
            $qb->andWhere('r.userId IN (:among)')->setParameter('among', $among);
        }

        return $qb->getQuery()->getArrayResult();
    }

    /**
     * @return list<int>
     */
    public function findAnsweredVersionIds(int $userId, ?Outcome $outcome = null): array
    {
        $qb = $this->createQueryBuilder('r')->select('IDENTITY(r.version)')->where('r.userId = :userId')->setParameter('userId', $userId);
        if ($outcome !== null) {
            $qb->andWhere('r.outcome = :outcome')->setParameter('outcome', $outcome);
        }
        $ids = $qb->getQuery()->getSingleColumnResult();

        return array_map(intval(...), $ids);
    }

    public function deleteForUser(int $userId): void
    {
        $this
            ->createQueryBuilder('r')
            ->delete()
            ->where('r.userId = :userId')
            ->setParameter('userId', $userId)
            ->getQuery()
            ->execute();
    }
}
