<?php declare(strict_types=1);

namespace Tests\Unit\Emails\Types;

use App\Emails\Types\AdminNotificationEmail;
use App\Emails\Types\AnnouncementEmail;
use App\Emails\Types\EventCommentEmail;
use App\Emails\Types\EventReminderEmail;
use App\Emails\Types\NotificationEventCanceledEmail;
use App\Emails\Types\NotificationMessageEmail;
use App\Emails\Types\PasswordResetEmail;
use App\Emails\Types\RsvpAggregatedEmail;
use App\Emails\Types\SupportNotificationEmail;
use App\Emails\Types\UpcomingDigestEmail;
use App\Emails\Types\VerificationRequestEmail;
use App\Emails\Types\WelcomeEmail;
use App\Entity\Event;
use App\Entity\Location;
use App\Entity\NotificationSettings;
use App\Entity\SupportRequest;
use App\Entity\User;
use App\Enum\SupportAudience;
use App\Filter\Email\AudienceFilterService;
use App\Filter\Event\FollowerEventNotificationFilterInterface;
use App\Publisher\UrlOwner\UrlOwnerProviderInterface;
use App\Repository\EventRepository;
use App\Repository\MessageRepository;
use App\Repository\UserRepository;
use App\Service\AppStateService;
use App\Service\Config\ConfigService;
use App\Service\Http\RequestHostResolver;
use App\Service\Seo\UrlOwnerService;
use App\Service\Support\RecipientResolver;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use Module\Email\Contract\BlocklistInterface;
use Module\Email\Contract\DateText;
use Module\Email\Contract\MailerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Contracts\Translation\TranslatorInterface;
use Tests\Unit\Emails\SampleFactoryTrait;

class EmailTypeSendTest extends TestCase
{
    use SampleFactoryTrait;

    private ConfigService $config;
    private BlocklistInterface $blocklist;
    private RequestHostResolver $host;

    protected function setUp(): void
    {
        $this->config = $this->createStub(ConfigService::class);
        $this->config->method('getMailerAddress')->willReturn(new Address('noreply@example.com'));
        $this->config->method('getHost')->willReturn('https://example.com');
        $this->config->method('getUrl')->willReturn('https://example.com');

        $this->blocklist = $this->createStub(BlocklistInterface::class);

        $this->host = $this->createStub(RequestHostResolver::class);
        $this->host->method('getSchemeAndHost')->willReturn('https://example.com');
        $this->host->method('getHost')->willReturn('example.com');
    }

    private function makeUser(
        string $email = 'user@example.com',
        string $name = 'Alice',
        string $locale = 'en',
        ?NotificationSettings $settings = null,
        bool $isNotification = true,
        ?DateTimeInterface $lastLogin = null,
        int $id = 1,
    ): User {
        $user = $this->createStub(User::class);
        $user->method('getEmail')->willReturn($email);
        $user->method('getName')->willReturn($name);
        $user->method('getLocale')->willReturn($locale);
        $user->method('getId')->willReturn($id);
        $user->method('getRegcode')->willReturn('TOKEN123');
        $user->method('isNotification')->willReturn($isNotification);
        $user->method('getLastLogin')->willReturn($lastLogin ?? new DateTimeImmutable('-24 hours'));
        $user->method('getNotificationSettings')->willReturn($settings ?? new NotificationSettings([]));

        return $user;
    }

    private function makeEvent(bool $hasRsvp = false): Event
    {
        $location = $this->createStub(Location::class);
        $location->method('getName')->willReturn('Main Hall');

        $event = $this->createStub(Event::class);
        $event->method('getStart')->willReturn(new DateTimeImmutable('2026-06-01 19:00:00'));
        $event->method('getLocation')->willReturn($location);
        $event->method('getTitle')->willReturn('Test Event');
        $event->method('getId')->willReturn(42);
        $event->method('hasRsvp')->willReturn($hasRsvp);

        return $event;
    }

    public function testAdminNotificationPassesItsRulesAndComposesOneMessage(): void
    {
        // Arrange
        $email = new AdminNotificationEmail($this->blocklist, $this->mockSampleFactory(), $this->createStub(MailerInterface::class), $this->config);
        $context = [
            'user' => $this->makeUser(),
            'sectionsHtml' => '<p>pending</p>',
        ];

        // Act
        $passes = $email->guardCheck($context);
        $messages = $email->compose($context);

        // Assert
        static::assertTrue($passes);
        static::assertCount(1, $messages);
    }

    public function testAnnouncementPassesItsRulesAndComposesOneMessage(): void
    {
        // Arrange
        $email = new AnnouncementEmail($this->blocklist, $this->mockSampleFactory(), $this->createStub(MailerInterface::class), $this->config, $this->host);
        $context = [
            'user' => $this->makeUser(),
            'renderedContent' => ['title' => 'Hello', 'content' => '<p>body</p>'],
            'announcementUrl' => 'https://example.com/announcement/1',
        ];

        // Act
        $passes = $email->guardCheck($context);
        $messages = $email->compose($context);

        // Assert
        static::assertTrue($passes);
        static::assertCount(1, $messages);
    }

    public function testNotificationEventCanceledPassesItsRulesAndComposesOneMessage(): void
    {
        // Arrange
        $email = new NotificationEventCanceledEmail(
            $this->blocklist,
            $this->mockSampleFactory(),
            $this->createStub(MailerInterface::class),
            $this->config,
            $this->host,
        );
        $context = [
            'user' => $this->makeUser(),
            'event' => $this->makeEvent(),
        ];

        // Act
        $passes = $email->guardCheck($context);
        $messages = $email->compose($context);

        // Assert
        static::assertTrue($passes);
        static::assertCount(1, $messages);
    }

    public function testNotificationMessagePassesItsRulesAndComposesOneMessage(): void
    {
        // Arrange
        $sender = $this->makeUser('sender@example.com', 'Bob', 'en', null, true, null, 2);

        $email = new NotificationMessageEmail(
            $this->blocklist,
            $this->mockSampleFactory(),
            $this->createStub(MailerInterface::class),
            $this->config,
            $this->createStub(MessageRepository::class),
        );
        $context = [
            'sender' => $sender,
            'recipient' => $this->makeUser(),
        ];

        // Act
        $passes = $email->guardCheck($context);
        $messages = $email->compose($context);

        // Assert
        static::assertTrue($passes);
        static::assertCount(1, $messages);
    }

    public function testPasswordResetPassesItsRulesAndComposesOneMessage(): void
    {
        // Arrange
        $email = new PasswordResetEmail($this->blocklist, $this->mockSampleFactory(), $this->createStub(MailerInterface::class), $this->config, $this->host);
        $context = [
            'user' => $this->makeUser(),
        ];

        // Act
        $passes = $email->guardCheck($context);
        $messages = $email->compose($context);

        // Assert
        static::assertTrue($passes);
        static::assertCount(1, $messages);
    }

    public function testSupportNotificationPassesItsRulesAndComposesOneMessage(): void
    {
        // Arrange
        $request = $this->createStub(SupportRequest::class);
        $request->method('getAudience')->willReturn(SupportAudience::Organizer);
        $request->method('getRequesterLabel')->willReturn('John');
        $request->method('getEmail')->willReturn('john@example.com');
        $request->method('getMessage')->willReturn('Help!');
        $request->method('getCreatedAt')->willReturn(new DateTimeImmutable('2026-01-01'));

        $admin = $this->makeUser('admin@example.com', 'Admin', id: 99);
        $resolver = $this->createStub(RecipientResolver::class);
        $resolver->method('resolve')->willReturn([$admin]);

        $email = new SupportNotificationEmail(
            $this->blocklist,
            $this->mockSampleFactory(),
            $this->createStub(MailerInterface::class),
            $this->config,
            $resolver,
            $this->createStub(LoggerInterface::class),
            $this->createStub(TranslatorInterface::class),
            $this->contentSanitizer(),
        );
        $context = [
            'request' => $request,
        ];

        // Act
        $passes = $email->guardCheck($context);
        $messages = $email->compose($context);

        // Assert
        static::assertTrue($passes);
        static::assertCount(1, $messages);
    }

    public function testVerificationRequestPassesItsRulesAndComposesOneMessage(): void
    {
        // Arrange
        $email = new VerificationRequestEmail(
            $this->blocklist,
            $this->mockSampleFactory(),
            $this->createStub(MailerInterface::class),
            $this->config,
            $this->host,
        );
        $context = [
            'user' => $this->makeUser(),
        ];

        // Act
        $passes = $email->guardCheck($context);
        $messages = $email->compose($context);

        // Assert
        static::assertTrue($passes);
        static::assertCount(1, $messages);
    }

    public function testWelcomePassesItsRulesAndComposesOneMessage(): void
    {
        // Arrange
        $email = new WelcomeEmail($this->blocklist, $this->mockSampleFactory(), $this->createStub(MailerInterface::class), $this->config, $this->host);
        $context = [
            'user' => $this->makeUser(),
        ];

        // Act
        $passes = $email->guardCheck($context);
        $messages = $email->compose($context);

        // Assert
        static::assertTrue($passes);
        static::assertCount(1, $messages);
    }

    public function testEventCommentPassesItsRulesAndComposesOneMessageCarryingTheComment(): void
    {
        // Arrange
        $email = new EventCommentEmail($this->blocklist, $this->mockSampleFactory(), $this->createStub(MailerInterface::class), $this->config);
        $context = [
            'user' => $this->makeUser(),
            'event' => $this->makeEvent(),
            'authorName' => 'Thea',
            'comment' => 'We meet at the café instead.',
        ];

        // Act
        $passes = $email->guardCheck($context);
        $messages = $email->compose($context);

        // Assert
        static::assertTrue($passes);
        static::assertCount(1, $messages);
        static::assertSame('Thea', $messages[0]->getContext()['authorName']);
        static::assertSame('We meet at the café instead.', $messages[0]->getContext()['comment']);
    }

    public function testEventReminderPassesItsRulesAndComposesOneMessage(): void
    {
        // Arrange
        $email = new EventReminderEmail(
            $this->blocklist,
            $this->mockSampleFactory(),
            $this->createStub(MailerInterface::class),
            $this->config,
            $this->createStub(EventRepository::class),
            $this->createStub(EntityManagerInterface::class),
            $this->createStub(TranslatorInterface::class),
        );
        $context = [
            'user' => $this->makeUser(),
            'event' => $this->makeEvent(),
        ];

        // Act
        $passes = $email->guardCheck($context);
        $messages = $email->compose($context);

        // Assert
        static::assertTrue($passes);
        static::assertCount(1, $messages);
    }

    public function testTheEventReminderCarriesTheMeetingLinkOfAnOnlineEvent(): void
    {
        // Arrange
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn(string $key, array $parameters = []): string => $key . ' ' . implode(' ', $parameters));
        $email = new EventReminderEmail(
            $this->blocklist,
            $this->mockSampleFactory(),
            $this->createStub(MailerInterface::class),
            $this->config,
            $this->createStub(EventRepository::class),
            $this->createStub(EntityManagerInterface::class),
            $translator,
        );
        $online = new Event()
            ->setStart(new DateTimeImmutable('2026-06-01 19:00:00'))
            ->setOnlineUrl('https://meet.example.org/room?a=1&b=2');
        $inPerson = new Event()
            ->setStart(new DateTimeImmutable('2026-06-01 19:00:00'))
            ->setLocation(new Location()->setName('Café <Brett>'));

        // Act
        $onlineContext = $email->compose(['user' => $this->makeUser(), 'event' => $online])[0]->getContext();
        $inPersonContext = $email->compose(['user' => $this->makeUser(), 'event' => $inPerson])[0]->getContext();

        // Assert
        $onlinePlace = $onlineContext['placeHtml'];
        static::assertInstanceOf(DateText::class, $onlinePlace);
        static::assertStringContainsString('email_event_reminder.online_heading', $onlinePlace->text);
        static::assertStringContainsString('email_event_reminder.online_hint <ma-date-0>', $onlinePlace->text);
        static::assertStringContainsString('<a class="button" href="https://meet.example.org/room?a=1&amp;b=2"', $onlinePlace->text);
        static::assertStringContainsString('rel="noopener noreferrer"', $onlinePlace->text);
        static::assertStringNotContainsString('email_event_reminder.place_venue', $onlinePlace->text);
        static::assertArrayHasKey('<ma-date-0>', $onlinePlace->dates);
        static::assertSame('', $onlineContext['eventLocation']);

        $inPersonPlace = $inPersonContext['placeHtml'];
        static::assertInstanceOf(DateText::class, $inPersonPlace);
        static::assertSame('<p>email_event_reminder.place_venue <strong>Café &lt;Brett&gt;</strong></p>', $inPersonPlace->text);
    }

    public function testTheEventCommentMailNeverCarriesTheMeetingLink(): void
    {
        // Arrange
        $email = new EventCommentEmail($this->blocklist, $this->mockSampleFactory(), $this->createStub(MailerInterface::class), $this->config);
        $event = new Event()
            ->setStart(new DateTimeImmutable('2026-06-01 19:00:00'))
            ->setOnlineUrl('https://meet.example.org/secret-room');

        // Act
        $context = $email->compose(['user' => $this->makeUser(), 'event' => $event, 'authorName' => 'Thea', 'comment' => 'See you'])[0]->getContext();

        // Assert
        static::assertStringNotContainsString('secret-room', (string) json_encode($context));
    }

    public function testRsvpAggregatedComposesWhenAttendeesPresent(): void
    {
        $recipient = $this->makeUser(id: 5);
        $attendee = $this->makeUser('a@a.com', 'Eve', 'en', null, true, null, 6);

        $emails = new RsvpAggregatedEmail(
            $this->blocklist,
            $this->mockSampleFactory(),
            $this->createStub(MailerInterface::class),
            $this->config,
            $this->createStub(EventRepository::class),
            $this->createStub(EntityManagerInterface::class),
        )->compose([
            'user' => $recipient,
            'event' => $this->makeEvent(),
            'attendeeMap' => [5 => ['attendees' => [$attendee]]],
        ]);

        static::assertCount(1, $emails);
    }

    public function testRsvpAggregatedIsSkippedWithoutAttendees(): void
    {
        // Arrange
        $email = new RsvpAggregatedEmail(
            $this->blocklist,
            $this->mockSampleFactory(),
            $this->createStub(MailerInterface::class),
            $this->config,
            $this->createStub(EventRepository::class),
            $this->createStub(EntityManagerInterface::class),
        );

        // Act
        $passes = $email->guardCheck(['user' => $this->makeUser(id: 5), 'event' => $this->makeEvent(), 'attendeeMap' => []]);

        // Assert
        static::assertFalse($passes);
    }

    public function testAnnouncementGuardCheckReturnsTrueWhenActive(): void
    {
        $user = $this->makeUser(settings: new NotificationSettings(['announcements' => true]));

        static::assertTrue(new AnnouncementEmail(
            $this->blocklist,
            $this->mockSampleFactory(),
            $this->createStub(MailerInterface::class),
            $this->config,
            $this->host,
        )->guardCheck([
            'user' => $user,
            'renderedContent' => ['title' => 't', 'content' => 'c'],
            'announcementUrl' => 'https://example.com/a/1',
        ]));
    }

    public function testAnnouncementGuardCheckReturnsFalseWhenInactive(): void
    {
        $user = $this->makeUser(settings: new NotificationSettings(['announcements' => false]));

        static::assertFalse(new AnnouncementEmail(
            $this->blocklist,
            $this->mockSampleFactory(),
            $this->createStub(MailerInterface::class),
            $this->config,
            $this->host,
        )->guardCheck([
            'user' => $user,
            'renderedContent' => ['title' => 't', 'content' => 'c'],
            'announcementUrl' => 'https://example.com/a/1',
        ]));
    }

    public function testNotificationMessageGuardCheckReturnsFalseWhenNotificationsOff(): void
    {
        $user = $this->makeUser(isNotification: false);

        static::assertFalse(new NotificationMessageEmail(
            $this->blocklist,
            $this->mockSampleFactory(),
            $this->createStub(MailerInterface::class),
            $this->config,
            $this->createStub(MessageRepository::class),
        )->guardCheck(['recipient' => $user, 'sender' => $this->makeUser('s@s.com', 'Sender', id: 99)]));
    }

    public function testNotificationMessageGuardCheckReturnsFalseWhenReceivedMessageOff(): void
    {
        $user = $this->makeUser(settings: new NotificationSettings(['receivedMessage' => false]));

        static::assertFalse(new NotificationMessageEmail(
            $this->blocklist,
            $this->mockSampleFactory(),
            $this->createStub(MailerInterface::class),
            $this->config,
            $this->createStub(MessageRepository::class),
        )->guardCheck(['recipient' => $user, 'sender' => $this->makeUser('s@s.com', 'Sender', id: 99)]));
    }

    public function testNotificationMessageGuardCheckIgnoresARecentLogin(): void
    {
        $user = $this->makeUser(settings: new NotificationSettings([
            'receivedMessage' => true,
        ]), lastLogin: new DateTimeImmutable('-10 minutes'));

        static::assertTrue(new NotificationMessageEmail(
            $this->blocklist,
            $this->mockSampleFactory(),
            $this->createStub(MailerInterface::class),
            $this->config,
            $this->createStub(MessageRepository::class),
        )->guardCheck(['recipient' => $user, 'sender' => $this->makeUser('s@s.com', 'Sender', id: 99)]));
    }

    public function testNotificationMessageGuardCheckReturnsTrueWhenAllPass(): void
    {
        $user = $this->makeUser(settings: new NotificationSettings([
            'receivedMessage' => true,
        ]));

        static::assertTrue(new NotificationMessageEmail(
            $this->blocklist,
            $this->mockSampleFactory(),
            $this->createStub(MailerInterface::class),
            $this->config,
            $this->createStub(MessageRepository::class),
        )->guardCheck(['recipient' => $user, 'sender' => $this->makeUser('s@s.com', 'Sender', id: 99)]));
    }

    public function testEventReminderGuardCheckThrowsForNonUserObject(): void
    {
        $email = new EventReminderEmail(
            $this->blocklist,
            $this->mockSampleFactory(),
            $this->createStub(MailerInterface::class),
            $this->config,
            $this->createStub(EventRepository::class),
            $this->createStub(EntityManagerInterface::class),
            $this->createStub(TranslatorInterface::class),
        );

        $this->expectException(InvalidArgumentException::class);
        $email->guardCheck(['user' => 'not-a-user', 'event' => $this->makeEvent()]);
    }

    public function testEventReminderGuardCheckReturnsFalseWhenNotificationsOff(): void
    {
        $email = new EventReminderEmail(
            $this->blocklist,
            $this->mockSampleFactory(),
            $this->createStub(MailerInterface::class),
            $this->config,
            $this->createStub(EventRepository::class),
            $this->createStub(EntityManagerInterface::class),
            $this->createStub(TranslatorInterface::class),
        );

        static::assertFalse($email->guardCheck([
            'user' => $this->makeUser(isNotification: false),
            'event' => $this->makeEvent(),
        ]));
    }

    public function testEventReminderGuardCheckReturnsFalseWhenReminderSettingOff(): void
    {
        $email = new EventReminderEmail(
            $this->blocklist,
            $this->mockSampleFactory(),
            $this->createStub(MailerInterface::class),
            $this->config,
            $this->createStub(EventRepository::class),
            $this->createStub(EntityManagerInterface::class),
            $this->createStub(TranslatorInterface::class),
        );
        $user = $this->makeUser(settings: new NotificationSettings(['eventReminder' => false]));

        static::assertFalse($email->guardCheck(['user' => $user, 'event' => $this->makeEvent()]));
    }

    public function testEventReminderGuardCheckReturnsTrueWhenAllPass(): void
    {
        $email = new EventReminderEmail(
            $this->blocklist,
            $this->mockSampleFactory(),
            $this->createStub(MailerInterface::class),
            $this->config,
            $this->createStub(EventRepository::class),
            $this->createStub(EntityManagerInterface::class),
            $this->createStub(TranslatorInterface::class),
        );
        $user = $this->makeUser(settings: new NotificationSettings(['eventReminder' => true]));

        static::assertTrue($email->guardCheck(['user' => $user, 'event' => $this->makeEvent()]));
    }

    public function testRsvpAggregatedGuardCheckReturnsFalseWhenNotificationsOff(): void
    {
        $email = new RsvpAggregatedEmail(
            $this->blocklist,
            $this->mockSampleFactory(),
            $this->createStub(MailerInterface::class),
            $this->config,
            $this->createStub(EventRepository::class),
            $this->createStub(EntityManagerInterface::class),
        );

        static::assertFalse($email->guardCheck([
            'user' => $this->makeUser(isNotification: false),
            'event' => $this->makeEvent(),
            'attendeeMap' => [],
        ]));
    }

    public function testRsvpAggregatedGuardCheckReturnsFalseWhenFollowingUpdatesOff(): void
    {
        $email = new RsvpAggregatedEmail(
            $this->blocklist,
            $this->mockSampleFactory(),
            $this->createStub(MailerInterface::class),
            $this->config,
            $this->createStub(EventRepository::class),
            $this->createStub(EntityManagerInterface::class),
        );
        $user = $this->makeUser(settings: new NotificationSettings(['followingUpdates' => false]));

        static::assertFalse($email->guardCheck(['user' => $user, 'event' => $this->makeEvent(), 'attendeeMap' => []]));
    }

    public function testRsvpAggregatedGuardCheckReturnsFalseWhenUserAlreadyRsvpd(): void
    {
        $email = new RsvpAggregatedEmail(
            $this->blocklist,
            $this->mockSampleFactory(),
            $this->createStub(MailerInterface::class),
            $this->config,
            $this->createStub(EventRepository::class),
            $this->createStub(EntityManagerInterface::class),
        );
        $user = $this->makeUser(settings: new NotificationSettings(['followingUpdates' => true]));

        static::assertFalse($email->guardCheck([
            'user' => $user,
            'event' => $this->makeEvent(hasRsvp: true),
            'attendeeMap' => [],
        ]));
    }

    public function testRsvpAggregatedGuardCheckReturnsTrueWhenAllPass(): void
    {
        $email = new RsvpAggregatedEmail(
            $this->blocklist,
            $this->mockSampleFactory(),
            $this->createStub(MailerInterface::class),
            $this->config,
            $this->createStub(EventRepository::class),
            $this->createStub(EntityManagerInterface::class),
        );
        $user = $this->makeUser(settings: new NotificationSettings(['followingUpdates' => true]));

        static::assertTrue($email->guardCheck(['user' => $user, 'event' => $this->makeEvent(), 'attendeeMap' => []]));
    }

    public function testRsvpAggregatedIncludesFollowerWhenFilterAllows(): void
    {
        $follower = $this->makeUser('f@example.com', 'Follower', id: 7);
        $attendee = $this->makeUserWithFollowers('a@example.com', 'Attendee', 8, [$follower]);
        $event = $this->makeEventWithAttendees([$attendee]);

        $eventRepo = $this->createStub(EventRepository::class);
        $eventRepo->method('findUpcomingEventsNeedingRsvpNotification')->willReturn([$event]);

        $allowFilter = $this->createStub(FollowerEventNotificationFilterInterface::class);
        $allowFilter->method('isFollowerAllowed')->willReturn(true);

        $email = new RsvpAggregatedEmail(
            $this->blocklist,
            $this->mockSampleFactory(),
            $this->createStub(MailerInterface::class),
            $this->config,
            $eventRepo,
            $this->createStub(EntityManagerInterface::class),
            [$allowFilter],
        );

        $contexts = $email->getDueContexts(new DateTimeImmutable('2026-05-30 12:00:00'));

        static::assertCount(1, $contexts);
        $attendeeMap = $contexts[0]->data['attendeeMap'];
        static::assertArrayHasKey(7, $attendeeMap);
        static::assertSame($follower, $attendeeMap[7]['recipient']);
    }

    public function testRsvpAggregatedDropsFollowerWhenFilterVetos(): void
    {
        $follower = $this->makeUser('f@example.com', 'Follower', id: 7);
        $attendee = $this->makeUserWithFollowers('a@example.com', 'Attendee', 8, [$follower]);
        $event = $this->makeEventWithAttendees([$attendee]);

        $eventRepo = $this->createStub(EventRepository::class);
        $eventRepo->method('findUpcomingEventsNeedingRsvpNotification')->willReturn([$event]);

        $denyFilter = $this->createStub(FollowerEventNotificationFilterInterface::class);
        $denyFilter->method('isFollowerAllowed')->willReturn(false);

        $email = new RsvpAggregatedEmail(
            $this->blocklist,
            $this->mockSampleFactory(),
            $this->createStub(MailerInterface::class),
            $this->config,
            $eventRepo,
            $this->createStub(EntityManagerInterface::class),
            [$denyFilter],
        );

        $contexts = $email->getDueContexts(new DateTimeImmutable('2026-05-30 12:00:00'));

        static::assertSame([], $contexts, 'event with no recipients should be dropped entirely');
    }

    public function testRsvpAggregatedFilterChainAndsAllResults(): void
    {
        $follower = $this->makeUser('f@example.com', 'Follower', id: 7);
        $attendee = $this->makeUserWithFollowers('a@example.com', 'Attendee', 8, [$follower]);
        $event = $this->makeEventWithAttendees([$attendee]);

        $eventRepo = $this->createStub(EventRepository::class);
        $eventRepo->method('findUpcomingEventsNeedingRsvpNotification')->willReturn([$event]);

        $allowFilter = $this->createStub(FollowerEventNotificationFilterInterface::class);
        $allowFilter->method('isFollowerAllowed')->willReturn(true);
        $denyFilter = $this->createStub(FollowerEventNotificationFilterInterface::class);
        $denyFilter->method('isFollowerAllowed')->willReturn(false);

        $email = new RsvpAggregatedEmail(
            $this->blocklist,
            $this->mockSampleFactory(),
            $this->createStub(MailerInterface::class),
            $this->config,
            $eventRepo,
            $this->createStub(EntityManagerInterface::class),
            [$allowFilter, $denyFilter],
        );

        $contexts = $email->getDueContexts(new DateTimeImmutable('2026-05-30 12:00:00'));

        static::assertSame([], $contexts, 'any veto in the chain drops the recipient');
    }

    private function makeUserWithFollowers(string $email, string $name, int $id, array $followers): User
    {
        $user = $this->createStub(User::class);
        $user->method('getEmail')->willReturn($email);
        $user->method('getName')->willReturn($name);
        $user->method('getLocale')->willReturn('en');
        $user->method('getId')->willReturn($id);
        $user->method('isNotification')->willReturn(true);
        $user->method('getNotificationSettings')->willReturn(new NotificationSettings([]));
        $user->method('getFollowers')->willReturn(new ArrayCollection($followers));

        return $user;
    }

    private function makeEventWithAttendees(array $attendees): Event
    {
        $event = $this->createStub(Event::class);
        $event->method('getId')->willReturn(42);
        $event->method('getStart')->willReturn(new DateTimeImmutable('2026-06-01 19:00:00'));
        $event->method('getRsvp')->willReturn(new ArrayCollection($attendees));

        return $event;
    }

    public function testUpcomingDigestGuardCheckReturnsTrueWhenSettingOn(): void
    {
        $eventRepo = $this->createStub(EventRepository::class);
        $eventRepo->method('findUpcomingEventsNotRsvpdByUser')->willReturn([$this->makeEvent()]);

        $email = new UpcomingDigestEmail(
            $this->blocklist,
            $this->mockSampleFactory(),
            $this->createStub(MailerInterface::class),
            $this->config,
            $eventRepo,
            $this->createStub(UserRepository::class),
            $this->createStub(AppStateService::class),
            [],
            new AudienceFilterService([]),
            $this->createStub(TranslatorInterface::class),
            new UrlOwnerService($this->config, []),
        );
        $user = $this->makeUser(settings: new NotificationSettings(['upcomingEvents' => true]));

        static::assertTrue($email->guardCheck([
            'user' => $user,
            'weekStart' => new DateTimeImmutable('2026-01-01'),
            'weekEnd' => new DateTimeImmutable('2026-01-08'),
        ]));
    }

    public function testUpcomingDigestLinksEachEventToItsOwnerHost(): void
    {
        // Arrange
        $eventRepo = $this->createStub(EventRepository::class);
        $eventRepo->method('findUpcomingEventsNotRsvpdByUser')->willReturn([$this->makeEvent()]);
        $owner = new class implements UrlOwnerProviderInterface {
            public function getOwnerHost(string $route, array $parameters): ?string
            {
                return $route === 'app_event_details' && $parameters['id'] === 42 ? 'https://weiqi.example.org' : null;
            }
        };
        $email = new UpcomingDigestEmail(
            $this->blocklist,
            $this->mockSampleFactory(),
            $this->createStub(MailerInterface::class),
            $this->config,
            $eventRepo,
            $this->createStub(UserRepository::class),
            $this->createStub(AppStateService::class),
            [],
            new AudienceFilterService([]),
            $this->createStub(TranslatorInterface::class),
            new UrlOwnerService($this->config, [$owner]),
        );
        $user = $this->makeUser(settings: new NotificationSettings(['upcomingEvents' => true]));

        // Act
        $messages = $email->compose([
            'user' => $user,
            'weekStart' => new DateTimeImmutable('2026-01-01'),
            'weekEnd' => new DateTimeImmutable('2026-01-08'),
        ]);

        // Assert
        static::assertStringContainsString('href="https://weiqi.example.org/en/event/42"', $messages[0]->getContext()['eventsHtml']->text);
    }

    public function testUpcomingDigestGuardCheckReturnsFalseWhenSettingOff(): void
    {
        $email = new UpcomingDigestEmail(
            $this->blocklist,
            $this->mockSampleFactory(),
            $this->createStub(MailerInterface::class),
            $this->config,
            $this->createStub(EventRepository::class),
            $this->createStub(UserRepository::class),
            $this->createStub(AppStateService::class),
            [],
            new AudienceFilterService([]),
            $this->createStub(TranslatorInterface::class),
            new UrlOwnerService($this->config, []),
        );
        $user = $this->makeUser(settings: new NotificationSettings(['upcomingEvents' => false]));

        static::assertFalse($email->guardCheck([
            'user' => $user,
            'weekStart' => new DateTimeImmutable('2026-01-01'),
            'weekEnd' => new DateTimeImmutable('2026-01-08'),
        ]));
    }
}
