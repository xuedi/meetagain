<?php declare(strict_types=1);

namespace App\Service\Event;

use App\Activity\ActivityService;
use App\Activity\Messages\AdminEventAnnounced;
use App\Emails\Types\EventAnnouncementEmail;
use App\Entity\Event;
use App\Entity\User;
use App\Enum\EventAnnouncementState;
use App\Enum\EventStatus;
use App\Filter\Email\AudienceFilterService;
use App\Repository\EventRepository;
use App\Repository\UserRepository;
use DateTimeImmutable;

readonly class Announcer
{
    public function __construct(
        private EventAnnouncementEmail $email,
        private UserRepository $userRepo,
        private EventRepository $eventRepo,
        private AudienceFilterService $audience,
        private ActivityService $activityService,
    ) {}

    public function state(Event $event, DateTimeImmutable $now): EventAnnouncementState
    {
        if ($event->getSeries() !== null) {
            return EventAnnouncementState::Series;
        }
        if ($event->getAnnouncementSentAt() !== null) {
            return EventAnnouncementState::Sent;
        }
        if (!in_array($event->getStatus(), EventStatus::VISIBLE, true)) {
            return EventAnnouncementState::Draft;
        }
        if ($event->isCanceled() || $event->getStart() <= $now) {
            return EventAnnouncementState::Closed;
        }

        return EventAnnouncementState::Open;
    }

    public function countRecipients(Event $event, User $sender): int
    {
        return count($this->recipients($event, $sender));
    }

    public function announce(Event $event, User $sender, DateTimeImmutable $now): ?int
    {
        if ($this->state($event, $now) !== EventAnnouncementState::Open) {
            return null;
        }

        $recipients = $this->recipients($event, $sender);
        if ($recipients === [] || !$this->eventRepo->claimAnnouncement($event, $now)) {
            return null;
        }

        foreach ($recipients as $recipient) {
            $this->email->send(['user' => $recipient, 'event' => $event]);
        }
        $this->activityService->log(AdminEventAnnounced::TYPE, $sender, [
            'event_id' => $event->getId(),
            'recipients' => count($recipients),
        ]);

        return count($recipients);
    }

    /** @return list<User> */
    private function recipients(Event $event, User $sender): array
    {
        $candidates = [];
        foreach ($this->userRepo->findAnnouncementSubscribers() as $user) {
            if ($user->getId() === $sender->getId() || $event->hasRsvp($user)) {
                continue;
            }
            if (!$user->getNotificationSettings()->eventAnnouncements) {
                continue;
            }

            $candidates[] = $user;
        }

        $recipients = [];
        foreach ($this->audience->eventAnnouncementAudience($event, $candidates) as $user) {
            if ($this->email->guardCheck(['user' => $user, 'event' => $event])) {
                $recipients[] = $user;
            }
        }

        return $recipients;
    }
}
