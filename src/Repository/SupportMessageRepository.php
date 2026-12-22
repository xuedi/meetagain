<?php declare(strict_types=1);

namespace App\Repository;

use App\Entity\SupportMessage;
use App\Entity\SupportRequest;
use App\Entity\User;
use App\Enum\SupportMessageAuthor;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;

/** @extends ServiceEntityRepository<SupportMessage> */
class SupportMessageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SupportMessage::class);
    }

    /** @return SupportMessage[] */
    public function findThread(SupportRequest $request): array
    {
        return $this
            ->createQueryBuilder('sm')
            ->addSelect('au')
            ->leftJoin('sm.authorUser', 'au')
            ->where('sm.supportRequest = :request')
            ->setParameter('request', $request)
            ->orderBy('sm.createdAt', SortDirection::Ascending)
            ->addOrderBy('sm.id', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /** @return list<SupportMessage> oldest first */
    public function findAboutRestriction(User $requester, string $restriction, ?DateTimeImmutable $since): array
    {
        $qb = $this
            ->createQueryBuilder('sm')
            ->join('sm.supportRequest', 'sr')
            ->where('sr.requester = :requester')
            ->andWhere('sr.restriction = :restriction')
            ->setParameter('requester', $requester)
            ->setParameter('restriction', $restriction)
            ->orderBy('sm.createdAt', SortDirection::Ascending)
            ->addOrderBy('sm.id', SortDirection::Ascending);
        if ($since !== null) {
            $qb->andWhere('sr.createdAt >= :since')->setParameter('since', $since);
        }

        return $qb->getQuery()->getResult();
    }

    public function countForRequest(SupportRequest $request): int
    {
        return (int) $this
            ->createQueryBuilder('sm')
            ->select('COUNT(sm.id)')
            ->where('sm.supportRequest = :request')
            ->setParameter('request', $request)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countTrailingRequesterMessages(SupportRequest $request): int
    {
        $authors = $this
            ->createQueryBuilder('sm')
            ->select('sm.author')
            ->where('sm.supportRequest = :request')
            ->setParameter('request', $request)
            ->orderBy('sm.createdAt', SortDirection::Descending)
            ->addOrderBy('sm.id', SortDirection::Descending)
            ->getQuery()
            ->getArrayResult();

        $trailing = 0;
        foreach ($authors as $row) {
            if ($row['author'] !== SupportMessageAuthor::Requester) {
                break;
            }

            $trailing++;
        }

        return $trailing;
    }
}
