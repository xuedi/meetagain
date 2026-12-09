<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\Booking;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\Voucher;
use SortDirection;

/**
 * @extends ServiceEntityRepository<Voucher>
 */
class VoucherRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Voucher::class);
    }

    /**
     * @return list<Voucher>
     */
    public function findForBooking(Booking $booking): array
    {
        return $this->findBy(['booking' => $booking], ['id' => 'ASC']);
    }

    /**
     * @return list<Voucher>
     */
    public function findForOrganization(Organization $organization): array
    {
        /** @var list<Voucher> */
        return $this
            ->createQueryBuilder('v')
            ->join('v.booking', 'b')
            ->where('b.organization = :organization')
            ->setParameter('organization', $organization)
            ->orderBy('v.id', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    public function findOneOfOrganization(Organization $organization, int $id): ?Voucher
    {
        /** @var ?Voucher */
        return $this
            ->createQueryBuilder('v')
            ->join('v.booking', 'b')
            ->where('b.organization = :organization')
            ->andWhere('v.id = :id')
            ->setParameter('organization', $organization)
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @param list<int> $bookingIds
     * @return array<int, int> booking id => voucher count
     */
    public function countsByBooking(array $bookingIds): array
    {
        if ($bookingIds === []) {
            return [];
        }
        $rows = $this
            ->createQueryBuilder('v')
            ->select('IDENTITY(v.booking) AS booking', 'COUNT(v.id) AS total')
            ->where('v.booking IN (:ids)')
            ->setParameter('ids', $bookingIds)
            ->groupBy('v.booking')
            ->getQuery()
            ->getArrayResult();
        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row['booking']] = (int) $row['total'];
        }

        return $counts;
    }
}
