<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\DuesRun;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Notice;
use Plugin\Association\Entity\NoticeKind;
use Plugin\Association\Entity\Organization;
use SortDirection;

/**
 * @extends ServiceEntityRepository<Notice>
 */
class NoticeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Notice::class);
    }

    public function findOneOfOrganization(Organization $organization, int $id): ?Notice
    {
        return $this->findOneBy(['organization' => $organization, 'id' => $id]);
    }

    /**
     * @return list<Notice>
     */
    public function findForOrganization(Organization $organization): array
    {
        return $this->findBy(['organization' => $organization], ['id' => 'ASC']);
    }

    /**
     * @return list<Notice>
     */
    public function findForRun(DuesRun $run): array
    {
        return $this->findBy(['run' => $run, 'kind' => NoticeKind::Dues], ['id' => 'ASC']);
    }

    /**
     * @return list<Notice>
     */
    public function findForPayer(Member $payer, ?NoticeKind $kind = null): array
    {
        $criteria = ['payer' => $payer];
        if ($kind !== null) {
            $criteria['kind'] = $kind;
        }

        return $this->findBy($criteria, ['createdAt' => 'DESC', 'id' => 'DESC']);
    }

    /**
     * @return list<Notice>
     */
    public function findUnsentLetters(Organization $organization, NoticeKind $kind): array
    {
        /** @var list<Notice> */
        return $this
            ->createQueryBuilder('n')
            ->where('n.organization = :organization')
            ->andWhere('n.kind = :kind')
            ->andWhere('n.sentOn IS NULL')
            ->setParameter('organization', $organization)
            ->setParameter('kind', $kind)
            ->orderBy('n.id', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }
}
