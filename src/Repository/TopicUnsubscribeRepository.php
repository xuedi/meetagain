<?php declare(strict_types=1);

namespace App\Repository;

use App\Entity\Topic;
use App\Entity\TopicUnsubscribe;
use App\Entity\User;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TopicUnsubscribe>
 */
class TopicUnsubscribeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TopicUnsubscribe::class);
    }

    public function isUnsubscribed(int $userId, int $topicId): bool
    {
        return $this->count(['user' => $userId, 'topic' => $topicId]) > 0;
    }

    /**
     * @return list<int>
     */
    public function findUserIdsForTopic(int $topicId): array
    {
        $ids = $this
            ->createQueryBuilder('s')
            ->select('IDENTITY(s.user)')
            ->where('s.topic = :topic')
            ->setParameter('topic', $topicId)
            ->getQuery()
            ->getSingleColumnResult();

        return array_map(intval(...), $ids);
    }

    public function unsubscribe(int $userId, int $topicId, DateTimeImmutable $at): void
    {
        $em = $this->getEntityManager();
        $user = $em->find(User::class, $userId);
        $topic = $em->find(Topic::class, $topicId);
        if ($user === null || $topic === null || $this->isUnsubscribed($userId, $topicId)) {
            return;
        }

        try {
            $em->persist(new TopicUnsubscribe($user, $topic, $at));
            $em->flush();
        } catch (UniqueConstraintViolationException) {
            return;
        }
    }

    public function resubscribe(int $userId, int $topicId): void
    {
        $this
            ->createQueryBuilder('s')
            ->delete()
            ->where('s.user = :user')
            ->andWhere('s.topic = :topic')
            ->setParameter('user', $userId)
            ->setParameter('topic', $topicId)
            ->getQuery()
            ->execute();
    }
}
