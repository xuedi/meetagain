<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\Donation;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\Receipt;

/**
 * @extends ServiceEntityRepository<Donation>
 */
class DonationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Donation::class);
    }

    /**
     * @return list<Donation>
     */
    public function findForOrganization(Organization $organization): array
    {
        return $this->findBy(['organization' => $organization], ['receivedOn' => 'DESC', 'id' => 'DESC']);
    }

    public function findOneOfOrganization(Organization $organization, int $id): ?Donation
    {
        return $this->findOneBy(['organization' => $organization, 'id' => $id]);
    }

    /**
     * @return list<Donation>
     */
    public function findForReceipt(Receipt $receipt): array
    {
        return $this->findBy(['receipt' => $receipt], ['receivedOn' => 'ASC', 'id' => 'ASC']);
    }

    /**
     * @return list<Donation>
     */
    public function findForMember(Member $member): array
    {
        return $this->findBy(['member' => $member], ['receivedOn' => 'DESC', 'id' => 'DESC']);
    }

    /**
     * @return list<Donation>
     */
    public function findUnreceipted(Organization $organization): array
    {
        return $this->findBy(['organization' => $organization, 'receipt' => null], ['receivedOn' => 'ASC', 'id' => 'ASC']);
    }
}
