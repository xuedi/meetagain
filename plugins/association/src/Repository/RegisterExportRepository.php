<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\RegisterExport;
use Plugin\Association\Entity\RegisterImport;
use SortDirection;

/**
 * @extends ServiceEntityRepository<RegisterExport>
 */
class RegisterExportRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RegisterExport::class);
    }

    /**
     * @return list<RegisterExport>
     */
    public function findForOrganization(Organization $organization): array
    {
        return $this
            ->createQueryBuilder('e')
            ->select('e, r')
            ->leftJoin('e.requester', 'r')
            ->where('e.organization = :organization')
            ->setParameter('organization', $organization)
            ->orderBy('e.exportedAt', SortDirection::Descending)
            ->addOrderBy('e.id', SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<RegisterExport>
     */
    public function findRequestedBy(Member $member): array
    {
        return $this->findBy(['requester' => $member], ['exportedAt' => 'ASC', 'id' => 'ASC']);
    }

    /**
     * @return list<RegisterExport>
     */
    public function findRequestedByUser(User $user): array
    {
        return $this
            ->createQueryBuilder('e')
            ->join('e.requester', 'r')
            ->where('r.user = :user')
            ->setParameter('user', $user)
            ->orderBy('e.exportedAt', SortDirection::Ascending)
            ->addOrderBy('e.id', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    public function findRequesterNumberInImport(RegisterImport $import): ?int
    {
        $numbers = $this
            ->createQueryBuilder('e')
            ->select('r.memberNumber')
            ->join('e.requester', 'r')
            ->where('r.registerImport = :import')
            ->setParameter('import', $import)
            ->orderBy('r.memberNumber', SortDirection::Ascending)
            ->setMaxResults(1)
            ->getQuery()
            ->getSingleColumnResult();

        return $numbers === [] ? null : (int) $numbers[0];
    }
}
