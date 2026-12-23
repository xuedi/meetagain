<?php declare(strict_types=1);

namespace Module\Task\Internal\Repository;

use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Module\Task\Internal\Action\RequestState;
use Module\Task\Internal\Entity\ActionRequest;
use SortDirection;

/**
 * @extends ServiceEntityRepository<ActionRequest>
 */
class ActionRequestRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ActionRequest::class);
    }

    public function save(ActionRequest $request): void
    {
        $em = $this->getEntityManager();
        $em->persist($request);
        $em->flush();
    }

    public function hasAnotherUnderway(ActionRequest $request, DateTimeImmutable $now): bool
    {
        return $this
            ->createQueryBuilder('r')
            ->select('r.id')
            ->where('r.identifier = :identifier')
            ->andWhere('r.id <> :id')
            ->andWhere('r.startedAt IS NOT NULL')
            ->andWhere('r.state = :pending OR r.leaseUntil > :now')
            ->setParameter('identifier', $request->getIdentifier())
            ->setParameter('id', $request->getId())
            ->setParameter('pending', RequestState::Pending->value)
            ->setParameter('now', $now)
            ->setMaxResults(1)
            ->getQuery()
            ->getArrayResult() !== [];
    }

    public function reattach(ActionRequest $request): ActionRequest
    {
        if ($this->getEntityManager()->contains($request)) {
            return $request;
        }

        return $this->find($request->getId()) ?? $request;
    }

    public function refresh(ActionRequest $request): void
    {
        $this->getEntityManager()->refresh($request);
    }

    /**
     * @return list<int>
     */
    public function findPendingIdsCreatedBefore(DateTimeImmutable $cutoff): array
    {
        $rows = $this
            ->createQueryBuilder('r')
            ->select('r.id')
            ->where('r.state = :pending')
            ->andWhere('r.createdAt <= :cutoff')
            ->setParameter('pending', RequestState::Pending->value)
            ->setParameter('cutoff', $cutoff)
            ->orderBy('r.id', SortDirection::Ascending)
            ->getQuery()
            ->getArrayResult();

        $ids = array_column($rows, 'id');

        return array_map(intval(...), $ids);
    }

    /**
     * @return list<ActionRequest>
     */
    public function findLeaseExpired(DateTimeImmutable $now): array
    {
        return $this
            ->createQueryBuilder('r')
            ->where('r.state = :running')
            ->andWhere('r.leaseUntil <= :now')
            ->setParameter('running', RequestState::Running->value)
            ->setParameter('now', $now)
            ->getQuery()
            ->getResult();
    }

    public function findOldestPendingCreatedAfter(DateTimeImmutable $after): ?DateTimeImmutable
    {
        $createdAt = $this
            ->createQueryBuilder('r')
            ->select('MIN(r.createdAt)')
            ->where('r.state = :pending')
            ->andWhere('r.createdAt > :after')
            ->setParameter('pending', RequestState::Pending->value)
            ->setParameter('after', $after)
            ->getQuery()
            ->getSingleScalarResult();

        return $createdAt === null ? null : new DateTimeImmutable((string) $createdAt);
    }

    public function findFirstLeaseEndAfter(DateTimeImmutable $after): ?DateTimeImmutable
    {
        $leaseUntil = $this
            ->createQueryBuilder('r')
            ->select('MIN(r.leaseUntil)')
            ->where('r.state = :running')
            ->andWhere('r.leaseUntil > :after')
            ->setParameter('running', RequestState::Running->value)
            ->setParameter('after', $after)
            ->getQuery()
            ->getSingleScalarResult();

        return $leaseUntil === null ? null : new DateTimeImmutable((string) $leaseUntil);
    }

    /**
     * @return list<ActionRequest>
     */
    public function findRecent(string $identifier, int $limit): array
    {
        return $this->findBy(['identifier' => $identifier], ['id' => 'DESC'], $limit);
    }

    public function clearRequesters(): int
    {
        return (int) $this
            ->createQueryBuilder('r')
            ->update()
            ->set('r.requestedBy', 'NULL')
            ->where('r.requestedBy IS NOT NULL')
            ->getQuery()
            ->execute();
    }

    public function replaceRequester(string $requestedBy, string $replacement): int
    {
        return (int) $this
            ->createQueryBuilder('r')
            ->update()
            ->set('r.requestedBy', ':replacement')
            ->where('LOWER(r.requestedBy) = :requestedBy')
            ->setParameter('replacement', $replacement)
            ->setParameter('requestedBy', mb_strtolower($requestedBy))
            ->getQuery()
            ->execute();
    }

    /**
     * @param array<string, string|int|bool|null> $values
     */
    public function findNewestContaining(string $identifier, array $values): ?ActionRequest
    {
        $requests = $this
            ->createQueryBuilder('r')
            ->where('r.identifier = :identifier')
            ->setParameter('identifier', $identifier)
            ->orderBy('r.id', SortDirection::Descending)
            ->getQuery()
            ->toIterable();

        foreach ($requests as $request) {
            if (array_intersect_assoc($values, $request->getValues()) === $values) {
                return $request;
            }
        }

        return null;
    }

    /**
     * @return array<string, ActionRequest> the newest request per action
     */
    public function findLatestPerIdentifier(): array
    {
        $latestIds = $this->createQueryBuilder('latest')->select('MAX(latest.id)')->groupBy('latest.identifier');
        $requests = $this->createQueryBuilder('r')->where(sprintf('r.id IN (%s)', $latestIds->getDQL()))->getQuery()->getResult();

        /** @var list<ActionRequest> $requests */
        $byIdentifier = [];
        foreach ($requests as $request) {
            $byIdentifier[$request->getIdentifier()] = $request;
        }

        return $byIdentifier;
    }
}
