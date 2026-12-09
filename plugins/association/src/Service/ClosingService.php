<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Activity\ActivityService;
use App\Entity\User;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Activity\Messages\BooksChanged;
use Plugin\Association\Entity\Booking;
use Plugin\Association\Entity\Closing;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Repository\BookingRepository;
use Plugin\Association\Repository\ClosingRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Translation\TranslatableMessage;

readonly class ClosingService
{
    public function __construct(
        private ClosingRepository $closings,
        private BookingRepository $bookings,
        private BooksService $books,
        private CashService $cash,
        private ActivityService $activity,
        private EntityManagerInterface $entityManager,
        private Connection $connection,
        private ClockInterface $clock,
    ) {}

    /**
     * @return list<Closing>
     */
    public function all(Organization $organization): array
    {
        return $this->closings->findForOrganization($organization);
    }

    public function last(Organization $organization): ?Closing
    {
        $closings = $this->all($organization);

        return $closings === [] ? null : $closings[array_key_last($closings)];
    }

    /**
     * @return list<TranslatableMessage>
     */
    public function violations(Organization $organization, DateTimeImmutable $through): array
    {
        $through = $through->setTime(0, 0);
        $violations = [];
        if ($through > $this->books->today()) {
            $violations[] = new TranslatableMessage('association_admin_closings.violation_future');
        }
        $closedThrough = $organization->getBooksClosedThrough();
        if ($closedThrough !== null && $through <= $closedThrough) {
            $violations[] = new TranslatableMessage('association_admin_closings.violation_not_later', ['%date%' => $closedThrough->format('Y-m-d')]);
        }
        $unbooked = count($this->books->unbookedEntries($organization, $through));
        if ($unbooked > 0) {
            $violations[] = new TranslatableMessage('association_admin_closings.violation_unbooked', ['%count%' => $unbooked]);
        }
        $boxes = count($this->cash->openBoxes($organization, $through));
        if ($boxes > 0) {
            $violations[] = new TranslatableMessage('association_admin_closings.violation_open_box', ['%count%' => $boxes]);
        }

        return $violations;
    }

    public function close(Organization $organization, DateTimeImmutable $through, ?User $actor): Closing
    {
        $closing = $this->entityManager->wrapInTransaction(function () use ($organization, $through, $actor): Closing {
            $this->connection->fetchOne('SELECT id FROM plg_association_organization WHERE id = ? FOR UPDATE', [(int) $organization->getId()]);
            $previous = $this->last($organization);
            $after = $previous?->getClosedThrough();
            $bookings = $this->bookings->findForClosing($organization, $after, $through);
            $closing = new Closing(
                $organization,
                $through,
                $after,
                $this->checksum($previous?->getChecksum(), $bookings),
                $previous?->getChecksum(),
                count($bookings),
                (string) $actor?->getName(),
                $this->clock->now(),
            );
            $this->entityManager->persist($closing);
            $organization->setBooksClosedThrough($through);
            $this->entityManager->flush();

            return $closing;
        });
        $this->activity->log(BooksChanged::TYPE, $actor, [
            'change' => BooksChanged::CLOSED,
            'id' => (int) $closing->getId(),
            'count' => $closing->getBookingCount(),
        ]);

        return $closing;
    }

    /**
     * @return array<int, bool> closing id => whether its checksum still matches
     */
    public function verify(Organization $organization): array
    {
        $results = [];
        $previousChecksum = null;
        $first = true;
        foreach ($this->all($organization) as $closing) {
            $chainFrom = $first ? $closing->getPreviousChecksum() : $previousChecksum;
            $bookings = $this->bookings->findForClosing($organization, $closing->getPreviousThrough(), $closing->getClosedThrough());
            $matches = $closing->getPreviousChecksum() === $chainFrom && $closing->getChecksum() === $this->checksum($chainFrom, $bookings);
            $results[(int) $closing->getId()] = $matches;
            $previousChecksum = $closing->getChecksum();
            $first = false;
        }

        return $results;
    }

    public function firstBroken(Organization $organization): ?Closing
    {
        foreach ($this->verify($organization) as $id => $matches) {
            if (!$matches) {
                return $this->closings->find($id);
            }
        }

        return null;
    }

    public function reseal(Organization $organization): void
    {
        $previousChecksum = null;
        $first = true;
        foreach ($this->all($organization) as $closing) {
            $chainFrom = $first ? $closing->getPreviousChecksum() : $previousChecksum;
            $bookings = $this->bookings->findForClosing($organization, $closing->getPreviousThrough(), $closing->getClosedThrough());
            $closing->reseal($this->checksum($chainFrom, $bookings), $chainFrom);
            $previousChecksum = $closing->getChecksum();
            $first = false;
        }
    }

    /**
     * @param list<Booking> $bookings
     */
    public function checksum(?string $previousChecksum, array $bookings): string
    {
        $lines = [];
        foreach ($bookings as $booking) {
            $lines[$booking->getVoucherNumber()] = $this->line($booking);
        }
        ksort($lines);

        return hash('sha256', ($previousChecksum ?? '') . "\n" . implode("\n", $lines));
    }

    private function line(Booking $booking): string
    {
        return implode('|', [
            $booking->getVoucherNumber(),
            $booking->getBookedOn()->format('Y-m-d'),
            $booking->getAccount()->getName(),
            (string) $booking->getAmount(),
            $booking->getCurrency(),
            (string) $booking->getCategory()?->getName(),
            (string) $booking->getSphere(),
            $booking->getText(),
            (string) $booking->getCounterparty(),
            (string) $booking->getReverses()?->getVoucherNumber(),
            (string) $booking->getTransfer()?->getVoucherNumber(),
        ]);
    }
}
