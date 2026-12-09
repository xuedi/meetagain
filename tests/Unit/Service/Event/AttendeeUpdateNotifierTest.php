<?php declare(strict_types=1);

namespace Tests\Unit\Service\Event;

use App\Emails\Types\EventCommentEmail;
use App\Entity\Event;
use App\Entity\NotificationSettings;
use App\Entity\User;
use App\Service\Event\AttendeeUpdateNotifier;
use DateTimeImmutable;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

class AttendeeUpdateNotifierTest extends TestCase
{
    public function testAPastEventSendsNothing(): void
    {
        // Arrange
        $email = $this->email();
        $email->expects(self::never())->method('send');
        $notifier = new AttendeeUpdateNotifier($email);
        $event = $this->event(attendees: [$this->user(2)], start: '-1 day');

        // Act
        $sent = $notifier->sendComment($event, $this->user(9), 'Moved inside.');

        // Assert
        self::assertSame(0, $sent);
        self::assertSame(0, $notifier->countForComment($event, $this->user(9)));
    }

    public function testTheAuthorIsSkipped(): void
    {
        // Arrange
        $author = $this->user(2);
        $email = $this->email();
        $email->expects(self::never())->method('send');
        $notifier = new AttendeeUpdateNotifier($email);
        $event = $this->event(attendees: [$author]);

        // Act
        $sent = $notifier->sendComment($event, $author, 'Moved inside.');

        // Assert
        self::assertSame(0, $sent);
        self::assertSame(0, $notifier->countForComment($event, $author));
    }

    public function testTheCreatorIsSkipped(): void
    {
        // Arrange
        $creator = $this->user(2);
        $email = $this->email();
        $email->expects(self::never())->method('send');
        $notifier = new AttendeeUpdateNotifier($email);
        $event = $this->event(attendees: [$creator], creator: $creator);

        // Act
        $sent = $notifier->sendComment($event, $this->user(9), 'Moved inside.');

        // Assert
        self::assertSame(0, $sent);
    }

    public function testAnAttendeeWhoOptedOutIsSkipped(): void
    {
        // Arrange
        $email = $this->email();
        $email->expects(self::never())->method('send');
        $notifier = new AttendeeUpdateNotifier($email);
        $event = $this->event(attendees: [$this->user(2, optedIn: false)]);

        // Act
        $sent = $notifier->sendComment($event, $this->user(9), 'Moved inside.');

        // Assert
        self::assertSame(0, $sent);
        self::assertSame(0, $notifier->countForComment($event, $this->user(9)));
    }

    public function testEveryRemainingAttendeeGetsTheCommentUnderTheAuthorsName(): void
    {
        // Arrange
        $author = $this->user(9, name: 'Thea');
        $contexts = [];
        $email = $this->email();
        $email
            ->expects(self::exactly(2))
            ->method('send')
            ->willReturnCallback(static function (array $context) use (&$contexts): int {
                $contexts[] = $context;

                return 1;
            });
        $notifier = new AttendeeUpdateNotifier($email);
        $event = $this->event(attendees: [$this->user(2), $this->user(3), $this->user(4, optedIn: false), $author]);

        // Act
        $sent = $notifier->sendComment($event, $author, 'Moved inside.');

        // Assert
        self::assertSame(2, $sent);
        self::assertSame(2, $notifier->countForComment($event, $author));
        self::assertSame(['Thea', 'Thea'], array_column($contexts, 'authorName'));
        self::assertSame(['Moved inside.', 'Moved inside.'], array_column($contexts, 'comment'));
    }

    private function email(): MockObject&EventCommentEmail
    {
        $email = $this->createMock(EventCommentEmail::class);
        $email
            ->method('guardCheck')
            ->willReturnCallback(static fn(array $context): bool => $context['user']->getNotificationSettings()->isActive('attendedEventUpdate'));

        return $email;
    }

    /** @param list<User> $attendees */
    private function event(array $attendees, ?User $creator = null, string $start = '+7 days'): Event
    {
        $event = new Event();
        $event->setStart(new DateTimeImmutable($start));
        $event->setUser($creator);
        foreach ($attendees as $attendee) {
            $event->addRsvp($attendee);
        }

        return $event;
    }

    private function user(int $id, bool $optedIn = true, string $name = 'Member'): User
    {
        $user = new User();
        new ReflectionProperty(User::class, 'id')->setValue($user, $id);
        $user->setName($name);
        $user->setNotificationSettings(new NotificationSettings(['attendedEventUpdate' => $optedIn]));

        return $user;
    }
}
