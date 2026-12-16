<?php declare(strict_types=1);

namespace Tests\Unit\Service\Event;

use App\Activity\ActivityService;
use App\Activity\Messages\AdminEventAnnounced;
use App\Emails\Types\EventAnnouncementEmail;
use App\Entity\Event;
use App\Entity\EventSeries;
use App\Entity\NotificationSettings;
use App\Entity\User;
use App\Enum\EventAnnouncementState;
use App\Enum\EventStatus;
use App\Filter\Email\AudienceFilterService;
use App\Filter\Email\EventAnnouncementAudienceFilterInterface;
use App\Repository\EventRepository;
use App\Repository\UserRepository;
use App\Service\Event\Announcer;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

class AnnouncerTest extends TestCase
{
    private const string NOW = '2026-12-16 12:00';

    /**
     * @return iterable<string, array{callable(Event): void, EventAnnouncementState}>
     */
    public static function states(): iterable
    {
        yield 'a published one-off event in the future' => [static fn(Event $event) => null, EventAnnouncementState::Open];
        yield 'a date of a series' => [static fn(Event $event) => $event->setSeries(new EventSeries()), EventAnnouncementState::Series];
        yield 'already announced' => [static fn(Event $event) => $event->setAnnouncementSentAt(new DateTimeImmutable(self::NOW)), EventAnnouncementState::Sent];
        yield 'a draft' => [static fn(Event $event) => $event->setStatus(EventStatus::Draft), EventAnnouncementState::Draft];
        yield 'canceled' => [static fn(Event $event) => $event->setCanceled(true), EventAnnouncementState::Closed];
        yield 'already started' => [static fn(Event $event) => $event->setStart(new DateTimeImmutable(self::NOW)), EventAnnouncementState::Closed];
    }

    #[DataProvider('states')]
    public function testTheStateFollowsTheEvent(callable $change, EventAnnouncementState $expected): void
    {
        // Arrange
        $event = $this->event();
        $change($event);

        // Act
        $state = $this->announcer()->state($event, new DateTimeImmutable(self::NOW));

        // Assert
        static::assertSame($expected, $state);
    }

    public function testTheSenderAttendeesAndOptedOutMembersAreLeftOut(): void
    {
        // Arrange
        $sender = $this->user(1);
        $attendee = $this->user(2);
        $optedOut = $this->user(3, announcements: false);
        $event = $this->event();
        $event->addRsvp($attendee);
        $announcer = $this->announcer(users: [$sender, $attendee, $optedOut, $this->user(4), $this->user(5)]);

        // Act
        $count = $announcer->countRecipients($event, $sender);

        // Assert
        static::assertSame(2, $count);
    }

    public function testAnAudienceFilterNarrowsTheRecipients(): void
    {
        // Arrange
        $filter = new class implements EventAnnouncementAudienceFilterInterface {
            public function filterEventAnnouncementAudience(Event $event, array $recipients): array
            {
                return array_values(array_filter($recipients, static fn(User $user): bool => $user->getId() !== 4));
            }
        };
        $announcer = $this->announcer(users: [$this->user(4), $this->user(5)], filters: [$filter]);

        // Act
        $count = $announcer->countRecipients($this->event(), $this->user(1));

        // Assert
        static::assertSame(1, $count);
    }

    public function testAnnouncingSendsOneMailPerRecipientAndLogsTheSend(): void
    {
        // Arrange
        $sender = $this->user(1);
        $email = $this->email();
        $email->expects(self::exactly(2))->method('send')->willReturn(1);
        $activity = $this->createMock(ActivityService::class);
        $activity->expects(self::once())->method('log')->with(AdminEventAnnounced::TYPE, $sender, ['event_id' => 7, 'recipients' => 2]);
        $announcer = $this->announcer(users: [$this->user(4), $this->user(5)], email: $email, activity: $activity);

        // Act
        $sent = $announcer->announce($this->event(), $sender, new DateTimeImmutable(self::NOW));

        // Assert
        static::assertSame(2, $sent);
    }

    public function testASecondAnnouncementLosesTheClaimAndSendsNothing(): void
    {
        // Arrange
        $email = $this->email();
        $email->expects(self::never())->method('send');
        $announcer = $this->announcer(users: [$this->user(4)], email: $email, claims: false);

        // Act
        $sent = $announcer->announce($this->event(), $this->user(1), new DateTimeImmutable(self::NOW));

        // Assert
        static::assertNull($sent);
    }

    public function testADateOfASeriesIsNeverAnnounced(): void
    {
        // Arrange
        $email = $this->email();
        $email->expects(self::never())->method('send');
        $event = $this->event();
        $event->setSeries(new EventSeries());
        $announcer = $this->announcer(users: [$this->user(4)], email: $email);

        // Act
        $sent = $announcer->announce($event, $this->user(1), new DateTimeImmutable(self::NOW));

        // Assert
        static::assertNull($sent);
    }

    /**
     * @param list<User> $users
     * @param list<EventAnnouncementAudienceFilterInterface> $filters
     */
    private function announcer(
        array $users = [],
        array $filters = [],
        ?EventAnnouncementEmail $email = null,
        ?ActivityService $activity = null,
        bool $claims = true,
    ): Announcer {
        $userRepo = $this->createStub(UserRepository::class);
        $userRepo->method('findAnnouncementSubscribers')->willReturn($users);
        $eventRepo = $this->createStub(EventRepository::class);
        $eventRepo->method('claimAnnouncement')->willReturn($claims);

        return new Announcer(
            $email ?? $this->stubEmail(),
            $userRepo,
            $eventRepo,
            new AudienceFilterService([], $filters),
            $activity ?? $this->createStub(ActivityService::class),
        );
    }

    private function stubEmail(): EventAnnouncementEmail
    {
        $email = $this->createStub(EventAnnouncementEmail::class);
        $email->method('guardCheck')->willReturn(true);

        return $email;
    }

    private function email(): MockObject&EventAnnouncementEmail
    {
        $email = $this->createMock(EventAnnouncementEmail::class);
        $email->method('guardCheck')->willReturn(true);

        return $email;
    }

    private function event(): Event
    {
        $event = new Event();
        new ReflectionProperty(Event::class, 'id')->setValue($event, 7);
        $event->setStart(new DateTimeImmutable(self::NOW)->modify('+7 days'));
        $event->setStatus(EventStatus::Published);

        return $event;
    }

    private function user(int $id, bool $announcements = true): User
    {
        $user = new User();
        new ReflectionProperty(User::class, 'id')->setValue($user, $id);
        $user->setNotificationSettings(new NotificationSettings(['eventAnnouncements' => $announcements]));

        return $user;
    }
}
