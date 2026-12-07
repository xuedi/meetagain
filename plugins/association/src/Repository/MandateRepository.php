<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\Mandate;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\RegisterImport;
use SortDirection;

/**
 * @extends ServiceEntityRepository<Mandate>
 */
class MandateRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Mandate::class);
    }

    /**
     * @return list<Mandate>
     */
    public function findForOrganization(Organization $organization): array
    {
        /** @var list<Mandate> */
        return $this
            ->createQueryBuilder('m')
            ->addSelect('p')
            ->join('m.payer', 'p')
            ->where('m.organization = :organization')
            ->setParameter('organization', $organization)
            ->orderBy('p.memberNumber', SortDirection::Ascending)
            ->addOrderBy('m.signedOn', SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }

    public function findOneOfOrganization(Organization $organization, int $id): ?Mandate
    {
        return $this->findOneBy(['organization' => $organization, 'id' => $id]);
    }

    public function findOneByReference(Organization $organization, string $reference): ?Mandate
    {
        return $this->findOneBy(['organization' => $organization, 'reference' => $reference]);
    }

    /**
     * @return list<Mandate>
     */
    public function findForPayer(Member $payer): array
    {
        return $this->findBy(['payer' => $payer], ['signedOn' => 'DESC', 'id' => 'DESC']);
    }

    /**
     * @return list<Mandate>
     */
    public function findForImport(RegisterImport $batch): array
    {
        return $this->findBy(['registerImport' => $batch]);
    }

    public function referenceExists(Organization $organization, string $reference): bool
    {
        return $this->count(['organization' => $organization, 'reference' => $reference]) > 0;
    }

    /**
     * @return list<Mandate>
     */
    public function findWithIban(): array
    {
        /** @var list<Mandate> */
        return $this->createQueryBuilder('m')->where('m.iban IS NOT NULL')->getQuery()->getResult();
    }

    public function countWithIban(): int
    {
        return (int) $this->createQueryBuilder('m')->select('COUNT(m.id)')->where('m.iban IS NOT NULL')->getQuery()->getSingleScalarResult();
    }

    public function findUsedPayerNumberInImport(RegisterImport $import): ?int
    {
        $numbers = $this
            ->createQueryBuilder('d')
            ->select('p.memberNumber')
            ->join('d.payer', 'p')
            ->where('d.registerImport = :import')
            ->andWhere('d.firstUsedOn IS NOT NULL')
            ->setParameter('import', $import)
            ->orderBy('p.memberNumber', SortDirection::Ascending)
            ->setMaxResults(1)
            ->getQuery()
            ->getSingleColumnResult();

        return $numbers === [] ? null : (int) $numbers[0];
    }
}
