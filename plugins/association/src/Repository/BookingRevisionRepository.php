<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\Booking;
use Plugin\Association\Entity\BookingRevision;

/**
 * @extends ServiceEntityRepository<BookingRevision>
 */
class BookingRevisionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BookingRevision::class);
    }

    /**
     * @return list<BookingRevision>
     */
    public function findForBooking(Booking $booking): array
    {
        return $this->findBy(['booking' => $booking], ['id' => 'ASC']);
    }
}
