<?php declare(strict_types=1);

namespace Tests\Unit\Emails\Types;

use App\Emails\Types\AdminNotificationEmail;
use App\Emails\Types\AnnouncementEmail;
use App\Emails\Types\EventAnnouncementEmail;
use App\Emails\Types\EventCommentDigestEmail;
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
use App\Enum\EmailType;
use App\Filter\Email\AudienceFilterService;
use App\Repository\CommentRepository;
use App\Repository\EventRepository;
use App\Repository\MessageRepository;
use App\Repository\UserRepository;
use App\Service\AppStateService;
use App\Service\Config\ConfigService;
use App\Service\Http\RequestHostResolver;
use App\Service\Seo\UrlOwnerService;
use App\Service\Support\RecipientResolver;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use Module\Email\Contract\BlocklistInterface;
use Module\Email\Contract\EmailInterface;
use Module\Email\Contract\MailerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Tests\Unit\Emails\SampleFactoryTrait;

class EmailTypesTest extends TestCase
{
    use SampleFactoryTrait;

    private const array LOCALES = ['en', 'de', 'zh', 'zt', 'fr', 'es', 'pt'];

    private ConfigService $config;
    private BlocklistInterface $blocklist;
    private RequestHostResolver $host;

    protected function setUp(): void
    {
        $this->config = $this->createStub(ConfigService::class);
        $this->blocklist = $this->createStub(BlocklistInterface::class);
        $this->host = $this->createStub(RequestHostResolver::class);
    }

    private function allTypes(): array
    {
        $eventRepo = $this->createStub(EventRepository::class);
        $em = $this->createStub(EntityManagerInterface::class);

        return [
            'AdminNotification' => new AdminNotificationEmail(
                $this->blocklist,
                $this->mockSampleFactory(),
                $this->createStub(MailerInterface::class),
                $this->config,
            ),
            'Announcement' => new AnnouncementEmail(
                $this->blocklist,
                $this->mockSampleFactory(),
                $this->createStub(MailerInterface::class),
                $this->config,
                $this->host,
            ),
            'EventReminder' => new EventReminderEmail(
                $this->blocklist,
                $this->mockSampleFactory(),
                $this->createStub(MailerInterface::class),
                $this->config,
                $eventRepo,
                $em,
                $this->createStub(TranslatorInterface::class),
            ),
            'EventComment' => new EventCommentEmail(
                $this->blocklist,
                $this->mockSampleFactory(),
                $this->createStub(MailerInterface::class),
                $this->config,
                $this->host,
            ),
            'EventAnnouncement' => new EventAnnouncementEmail(
                $this->blocklist,
                $this->mockSampleFactory(),
                $this->createStub(MailerInterface::class),
                $this->config,
                $this->createStub(TranslatorInterface::class),
            ),
            'EventCommentDigest' => new EventCommentDigestEmail(
                $this->blocklist,
                $this->mockSampleFactory(),
                $this->createStub(MailerInterface::class),
                $this->config,
                $this->createStub(CommentRepository::class),
                $eventRepo,
                $this->createStub(AppStateService::class),
            ),
            'NotificationEventCanceled' => new NotificationEventCanceledEmail(
                $this->blocklist,
                $this->mockSampleFactory(),
                $this->createStub(MailerInterface::class),
                $this->config,
                $this->host,
            ),
            'NotificationMessage' => new NotificationMessageEmail(
                $this->blocklist,
                $this->mockSampleFactory(),
                $this->createStub(MailerInterface::class),
                $this->config,
                $this->createStub(MessageRepository::class),
            ),
            'PasswordReset' => new PasswordResetEmail(
                $this->blocklist,
                $this->mockSampleFactory(),
                $this->createStub(MailerInterface::class),
                $this->config,
                $this->host,
            ),
            'RsvpAggregated' => new RsvpAggregatedEmail(
                $this->blocklist,
                $this->mockSampleFactory(),
                $this->createStub(MailerInterface::class),
                $this->config,
                $eventRepo,
                $em,
            ),
            'SupportNotification' => new SupportNotificationEmail(
                $this->blocklist,
                $this->mockSampleFactory(),
                $this->createStub(MailerInterface::class),
                $this->config,
                $this->createStub(RecipientResolver::class),
                $this->createStub(LoggerInterface::class),
                $this->createStub(TranslatorInterface::class),
                $this->contentSanitizer(),
            ),
            'UpcomingDigest' => new UpcomingDigestEmail(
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
            ),
            'VerificationRequest' => new VerificationRequestEmail(
                $this->blocklist,
                $this->mockSampleFactory(),
                $this->createStub(MailerInterface::class),
                $this->config,
                $this->host,
            ),
            'Welcome' => new WelcomeEmail($this->blocklist, $this->mockSampleFactory(), $this->createStub(MailerInterface::class), $this->config, $this->host),
        ];
    }

    public static function emailTypeProvider(): iterable
    {
        // Keys must match what allTypes() returns; instances are built in the test body
        // because setUp() hasn't run yet when the provider executes.
        yield 'AdminNotification' => ['AdminNotification'];
        yield 'Announcement' => ['Announcement'];
        yield 'EventReminder' => ['EventReminder'];
        yield 'EventComment' => ['EventComment'];
        yield 'EventAnnouncement' => ['EventAnnouncement'];
        yield 'EventCommentDigest' => ['EventCommentDigest'];
        yield 'NotificationEventCanceled' => ['NotificationEventCanceled'];
        yield 'NotificationMessage' => ['NotificationMessage'];
        yield 'PasswordReset' => ['PasswordReset'];
        yield 'RsvpAggregated' => ['RsvpAggregated'];
        yield 'SupportNotification' => ['SupportNotification'];
        yield 'UpcomingDigest' => ['UpcomingDigest'];
        yield 'VerificationRequest' => ['VerificationRequest'];
        yield 'Welcome' => ['Welcome'];
    }

    #[DataProvider('emailTypeProvider')]
    public function testGetDisplayMockDataHasRequiredKeys(string $key): void
    {
        // Arrange
        $email = $this->allTypes()[$key];

        // Act
        $data = $email->getDisplayMockData('en');

        // Assert
        static::assertArrayHasKey('subject', $data, "{$key}: missing 'subject'");
        static::assertArrayHasKey('context', $data, "{$key}: missing 'context'");
        static::assertIsString($data['subject'], "{$key}: 'subject' must be a string");
        static::assertNotEmpty($data['subject'], "{$key}: 'subject' must not be empty");
        static::assertIsArray($data['context'], "{$key}: 'context' must be an array");
    }

    #[DataProvider('emailTypeAndLocaleProvider')]
    public function testGetDisplayMockDataCarriesTheRequestedLocale(string $key, string $locale): void
    {
        // Arrange
        $email = $this->allTypes()[$key];

        // Act
        $context = $email->getDisplayMockData($locale)['context'];

        // Assert
        static::assertSame($locale, $context['lang'] ?? null, "{$key}: 'lang' must equal the requested locale");
    }

    #[DataProvider('emailTypeAndLocaleProvider')]
    public function testGetDisplayMockDataLinksCarryOneLocaleSegment(string $key, string $locale): void
    {
        // Arrange
        $email = $this->allTypes()[$key];

        // Act
        $context = $email->getDisplayMockData($locale)['context'];

        // Assert
        foreach ($context as $name => $value) {
            if (!is_string($value)) {
                continue;
            }
            static::assertStringNotContainsString(sprintf('/%s/%s/', $locale, $locale), $value, "{$key}: '{$name}' repeats the locale segment");
        }
    }

    public static function emailTypeAndLocaleProvider(): iterable
    {
        foreach (self::emailTypeProvider() as $key => $case) {
            foreach (self::LOCALES as $locale) {
                yield "{$key} in {$locale}" => [$case[0], $locale];
            }
        }
    }

    #[DataProvider('emailTypeProvider')]
    public function testGetIdentifierMatchesEmailTypeEnum(string $key): void
    {
        // Arrange
        $email = $this->allTypes()[$key];

        // Act
        $identifier = $email->getIdentifier();

        // Assert
        $validValues = array_map(static fn(EmailType $t) => $t->value, EmailType::cases());
        static::assertContains($identifier, $validValues, "{$key}: identifier '{$identifier}' not in EmailType enum");
    }

    #[DataProvider('emailTypeProvider')]
    public function testImplementsEmailInterface(string $key): void
    {
        static::assertInstanceOf(EmailInterface::class, $this->allTypes()[$key]);
    }

    public function testAdminNotificationGuardCheckThrowsOnEmptyContext(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new AdminNotificationEmail($this->blocklist, $this->mockSampleFactory(), $this->createStub(MailerInterface::class), $this->config)->guardCheck([]);
    }

    public function testNotificationEventCanceledGuardCheckThrowsOnEmptyContext(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new NotificationEventCanceledEmail(
            $this->blocklist,
            $this->mockSampleFactory(),
            $this->createStub(MailerInterface::class),
            $this->config,
            $this->host,
        )->guardCheck([]);
    }

    public function testPasswordResetGuardCheckThrowsOnEmptyContext(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new PasswordResetEmail(
            $this->blocklist,
            $this->mockSampleFactory(),
            $this->createStub(MailerInterface::class),
            $this->config,
            $this->host,
        )->guardCheck([]);
    }

    public function testSupportNotificationGuardCheckThrowsOnEmptyContext(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new SupportNotificationEmail(
            $this->blocklist,
            $this->mockSampleFactory(),
            $this->createStub(MailerInterface::class),
            $this->config,
            $this->createStub(RecipientResolver::class),
            $this->createStub(LoggerInterface::class),
            $this->createStub(TranslatorInterface::class),
            $this->contentSanitizer(),
        )->guardCheck([]);
    }

    public function testVerificationRequestGuardCheckThrowsOnEmptyContext(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new VerificationRequestEmail(
            $this->blocklist,
            $this->mockSampleFactory(),
            $this->createStub(MailerInterface::class),
            $this->config,
            $this->host,
        )->guardCheck([]);
    }

    public function testWelcomeGuardCheckThrowsOnEmptyContext(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new WelcomeEmail($this->blocklist, $this->mockSampleFactory(), $this->createStub(MailerInterface::class), $this->config, $this->host)->guardCheck([]);
    }
}
