<?php declare(strict_types=1);

namespace Module\Acknowledgement\Internal\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Module\Acknowledgement\Internal\Entity\Page;
use Module\Acknowledgement\Internal\Entity\Version;
use SortDirection;

/** @extends ServiceEntityRepository<Version> */
class VersionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Version::class);
    }

    public function findNewest(Page $page): ?Version
    {
        return $this->findOneBy(['page' => $page], ['number' => 'DESC']);
    }

    public function findNewestAsking(Page $page): ?Version
    {
        return $this->findOneBy(['page' => $page, 'consentRequired' => true], ['number' => 'DESC']);
    }

    public function findNumber(Page $page, int $number): ?Version
    {
        return $this->findOneBy(['page' => $page, 'number' => $number]);
    }

    /**
     * @return list<Version> newest first
     */
    public function findHistory(Page $page): array
    {
        return array_values($this->findBy(['page' => $page], ['number' => 'DESC']));
    }

    /**
     * @return list<Version> newest first
     */
    public function findBefore(Version $version): array
    {
        return $this
            ->createQueryBuilder('v')
            ->where('v.page = :page')
            ->andWhere('v.number < :number')
            ->setParameter('page', $version->getPage())
            ->setParameter('number', $version->getNumber())
            ->orderBy('v.number', SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Version> the newest asking version of each page
     */
    public function findAsking(): array
    {
        $newest = $this
            ->getEntityManager()
            ->createQueryBuilder()
            ->select('MAX(n.number)')
            ->from(Version::class, 'n')
            ->where('n.page = v.page')
            ->andWhere('n.consentRequired = true')
            ->getDQL();

        return $this
            ->createQueryBuilder('v')
            ->addSelect('p')
            ->join('v.page', 'p')
            ->where('v.consentRequired = true')
            ->andWhere(sprintf('v.number = (%s)', $newest))
            ->orderBy('p.id', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }
}
