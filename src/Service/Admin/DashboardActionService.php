<?php declare(strict_types=1);

namespace App\Service\Admin;

use App\Filter\Admin\Dashboard\DashboardScope;
use App\Repository\EventRepository;
use App\Repository\ImageRepository;
use App\Repository\MessageRepository;
use App\Repository\UserRepository;
use DateTimeImmutable;
use Module\Email\Contract\SendlogInterface;

readonly class DashboardActionService
{
    public function __construct(
        private EventRepository $eventRepo,
        private UserRepository $userRepo,
        private SendlogInterface $sendlog,
        private ImageRepository $imageRepo,
        private MessageRepository $messageRepo,
    ) {}

    public function getActionItems(): array
    {
        $queue = $this->sendlog->stats();

        return [
            'reportedImages' => $this->imageRepo->getReportedCount(),
            'staleEmails' => $queue->stale,
            'pendingEmails' => $queue->pending,
        ];
    }

    public function getActiveUsersCount(?DashboardScope $scope = null): int
    {
        return $this->userRepo->getRecentlyActiveCount(7, $scope?->userIds());
    }

    public function getPastEventsWithoutPhotos(int $limit = 5, ?DashboardScope $scope = null): array
    {
        return $this->eventRepo->getPastEventsWithoutPhotos($limit, $scope?->eventIds());
    }

    public function getSeriesCount(?DashboardScope $scope = null): int
    {
        return $this->eventRepo->getSeriesCount($scope?->eventIds());
    }

    public function getUnverifiedCount(): int
    {
        return $this->userRepo->getUnverifiedCount();
    }

    /**
     * @return array{total: int, unread: int}
     */
    public function getMessageStats(?DashboardScope $scope = null): array
    {
        return $this->messageRepo->getSystemStats($scope?->userIds());
    }

    public function getMembersThisWeek(int $year, int $week, ?DashboardScope $scope = null): int
    {
        $start = new DateTimeImmutable()->setISODate($year, $week);

        return $this->userRepo->countCreatedSince($start, $scope?->userIds());
    }

    /**
     * @return array<\App\Entity\Event>
     */
    public function getUpcomingEventsLowRsvp(int $daysAhead = 14, int $minYes = 3, ?DashboardScope $scope = null): array
    {
        return $this->eventRepo->findUpcomingWithLowRsvp($daysAhead, $minYes, $scope?->eventIds());
    }
}
