<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\Assembly;
use Plugin\Association\Entity\Delivery;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use SortDirection;

/**
 * @extends ServiceEntityRepository<Delivery>
 */
class DeliveryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Delivery::class);
    }

    /**
     * @return list<Delivery>
     */
    public function findForAssembly(Assembly $assembly): array
    {
        return $this
            ->createQueryBuilder('d')
            ->innerJoin('d.member', 'm')
            ->addSelect('m')
            ->where('d.assembly = :assembly')
            ->setParameter('assembly', $assembly)
            ->orderBy('m.memberNumber', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    public function findOneOfAssembly(Assembly $assembly, int $id): ?Delivery
    {
        return $this->findOneBy(['assembly' => $assembly, 'id' => $id]);
    }

    /**
     * @return list<Delivery>
     */
    public function findForOrganization(Organization $organization): array
    {
        return $this
            ->createQueryBuilder('d')
            ->innerJoin('d.assembly', 'a')
            ->where('a.organization = :organization')
            ->setParameter('organization', $organization)
            ->orderBy('d.id', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Delivery>
     */
    public function findForMember(Member $member): array
    {
        return $this->findBy(['member' => $member], ['id' => 'ASC']);
    }

    /**
     * @return list<Delivery>
     */
    public function findForUser(User $user): array
    {
        return $this
            ->createQueryBuilder('d')
            ->innerJoin('d.member', 'm')
            ->where('m.user = :user')
            ->setParameter('user', $user)
            ->orderBy('d.id', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    public function forgetAddressesOf(Member $member): void
    {
        $this
            ->createQueryBuilder('d')
            ->update()
            ->set('d.address', ':none')
            ->where('d.member = :member')
            ->setParameter('none', null)
            ->setParameter('member', $member)
            ->getQuery()
            ->execute();
    }
}
