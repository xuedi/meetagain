<?php declare(strict_types=1);

namespace Module\Acknowledgement\Internal\Repository;

use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\Persistence\ManagerRegistry;
use Module\Acknowledgement\Contract\Outcome;
use Module\Acknowledgement\Internal\Entity\Page;
use Module\Acknowledgement\Internal\Entity\Record;
use Module\Acknowledgement\Internal\Entity\Version;
use SortDirection;

/** @extends ServiceEntityRepository<Page> */
class PageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Page::class);
    }

    public function findByCmsId(int $cmsId): ?Page
    {
        return $this->findOneBy(['cmsId' => $cmsId]);
    }

    /**
     * @return list<Page>
     */
    public function findInOrder(): array
    {
        return array_values($this->findBy([], ['id' => 'ASC']));
    }

    /**
     * @return list<Page> pages with a mandatory version of which the member declined some version
     */
    public function findMandatoryDeclinedBy(int $userId): array
    {
        return $this
            ->createQueryBuilder('p')
            ->join(Version::class, 'm', Join::ON, 'm.page = p AND m.mandatory = true')
            ->join(Version::class, 'v', Join::ON, 'v.page = p')
            ->join(Record::class, 'r', Join::ON, 'r.version = v AND r.userId = :userId AND r.outcome = :declined')
            ->setParameter('userId', $userId)
            ->setParameter('declined', Outcome::Declined)
            ->orderBy('p.id', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    public function stampEdited(int $cmsId, DateTimeImmutable $moment): void
    {
        $this
            ->createQueryBuilder('p')
            ->update()
            ->set('p.editedAt', ':moment')
            ->where('p.cmsId = :cmsId')
            ->setParameter('moment', $moment)
            ->setParameter('cmsId', $cmsId)
            ->getQuery()
            ->execute();
    }
}
