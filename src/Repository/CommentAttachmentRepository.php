<?php declare(strict_types=1);

namespace App\Repository;

use App\Entity\CommentAttachment;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;

/**
 * @extends ServiceEntityRepository<CommentAttachment>
 */
class CommentAttachmentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CommentAttachment::class);
    }

    /**
     * @return list<CommentAttachment>
     */
    public function findForTarget(string $targetType, int $targetId): array
    {
        return $this
            ->createQueryBuilder('a')
            ->innerJoin('a.comment', 'c')
            ->where('c.targetType = :targetType')
            ->andWhere('c.targetId = :targetId')
            ->setParameter('targetType', $targetType)
            ->setParameter('targetId', $targetId)
            ->getQuery()
            ->getResult();
    }

    /**
     * @param array<int> $targetIds
     * @return list<CommentAttachment>
     */
    public function findForTargets(string $targetType, array $targetIds): array
    {
        if ($targetIds === []) {
            return [];
        }

        return $this
            ->createQueryBuilder('a')
            ->innerJoin('a.comment', 'c')
            ->addSelect('c')
            ->where('c.targetType = :targetType')
            ->andWhere('c.targetId IN (:targetIds)')
            ->setParameter('targetType', $targetType)
            ->setParameter('targetIds', $targetIds)
            ->orderBy('a.id', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<CommentAttachment>
     */
    public function findUploadedBy(User $uploader): array
    {
        return $this->findBy(['uploader' => $uploader], ['id' => 'ASC']);
    }

    /**
     * @return list<CommentAttachment>
     */
    public function findAfterId(?int $afterId, int $limit): array
    {
        $qb = $this->createQueryBuilder('a')->orderBy('a.id', SortDirection::Ascending)->setMaxResults($limit);
        if ($afterId !== null) {
            $qb->andWhere('a.id > :afterId')->setParameter('afterId', $afterId);
        }

        return $qb->getQuery()->getResult();
    }
}
