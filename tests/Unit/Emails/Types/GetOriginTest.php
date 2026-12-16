<?php declare(strict_types=1);

namespace Tests\Unit\Emails\Types;

use App\Emails\EmailAbstract;
use App\Emails\MockSampleFactory;
use App\Emails\Types\EventAnnouncementEmail;
use App\Emails\Types\EventCommentDigestEmail;
use App\Emails\Types\EventCommentEmail;
use App\Emails\Types\EventReminderEmail;
use App\Emails\Types\NotificationEventCanceledEmail;
use App\Emails\Types\NotificationMessageEmail;
use App\Emails\Types\PasswordResetEmail;
use App\Emails\Types\RsvpAggregatedEmail;
use App\Emails\Types\SeriesRescheduledEmail;
use App\Emails\Types\VerificationRequestEmail;
use App\Emails\Types\WelcomeEmail;
use App\Entity\Event;
use App\Entity\User;
use App\Repository\EventRepository;
use App\Service\Config\ConfigService;
use Doctrine\ORM\EntityManagerInterface;
use Module\Email\Contract\BlocklistInterface;
use Module\Email\Contract\MailerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Contracts\Translation\TranslatorInterface;
use Tests\Unit\Emails\SampleFactoryTrait;

class GetOriginTest extends TestCase
{
    use SampleFactoryTrait;

    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function eventOriginTypes(): iterable
    {
        yield 'event reminder' => [EventReminderEmail::class, 'event'];
        yield 'rsvp aggregated' => [RsvpAggregatedEmail::class, 'event'];
        yield 'event canceled' => [NotificationEventCanceledEmail::class, 'event'];
        yield 'event comment sent' => [EventCommentEmail::class, 'event'];
        yield 'series rescheduled' => [SeriesRescheduledEmail::class, 'event'];
        yield 'event announcement' => [EventAnnouncementEmail::class, 'event'];
        yield 'event comment digest' => [EventCommentDigestEmail::class, 'event'];
    }

    #[DataProvider('eventOriginTypes')]
    public function testAnEventDrivenTypeReportsItsEvent(string $class, string $key): void
    {
        // Arrange
        $event = new Event();
        $emailType = $this->build($class);

        // Act & Assert
        static::assertSame($event, $emailType->getOrigin([$key => $event]));
        static::assertNull($emailType->getOrigin([]));
        static::assertNull($emailType->getOrigin([$key => 'not an event']));
    }

    public function testWelcomeReportsTheApprovedUserRatherThanWhoeverApprovedThem(): void
    {
        // Arrange
        $user = new User();
        $emailType = $this->build(WelcomeEmail::class);

        // Act & Assert
        static::assertSame($user, $emailType->getOrigin(['user' => $user]));
        static::assertNull($emailType->getOrigin([]));
    }

    public function testANotificationMessageReportsItsRecipientNotItsSender(): void
    {
        // Arrange
        $recipient = new User();
        $sender = new User();
        $emailType = $this->build(NotificationMessageEmail::class);

        // Act & Assert
        static::assertSame($recipient, $emailType->getOrigin(['recipient' => $recipient, 'sender' => $sender]));
        static::assertNull($emailType->getOrigin(['sender' => $sender]));
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function requestTimeTypes(): iterable
    {
        yield 'verification request' => [VerificationRequestEmail::class];
        yield 'password reset' => [PasswordResetEmail::class];
    }

    #[DataProvider('requestTimeTypes')]
    public function testATypeSentBeforeAnyMembershipExistsClaimsNoOrigin(string $class): void
    {
        // Arrange
        $emailType = $this->build($class);

        // Act & Assert
        static::assertNull($emailType->getOrigin(['user' => new User()]));
    }

    private function build(string $class): EmailAbstract
    {
        $blocklist = $this->createStub(BlocklistInterface::class);
        $samples = $this->mockSampleFactory();
        $mailer = $this->createStub(MailerInterface::class);
        $config = $this->createStub(ConfigService::class);

        return match ($class) {
            EventReminderEmail::class => new EventReminderEmail(
                $blocklist,
                $samples,
                $mailer,
                $config,
                $this->createStub(EventRepository::class),
                $this->createStub(EntityManagerInterface::class),
                $this->createStub(TranslatorInterface::class),
            ),
            default => $this->buildViaReflection($class, $blocklist, $samples, $mailer, $config),
        };
    }

    private function buildViaReflection(
        string $class,
        BlocklistInterface $blocklist,
        MockSampleFactory $samples,
        MailerInterface $mailer,
        ConfigService $config,
    ): EmailAbstract {
        $arguments = [];
        foreach (new ReflectionClass($class)->getConstructor()?->getParameters() ?? [] as $parameter) {
            $type = (string) $parameter->getType();
            $arguments[] = match ($type) {
                BlocklistInterface::class => $blocklist,
                MockSampleFactory::class => $samples,
                MailerInterface::class => $mailer,
                ConfigService::class => $config,
                'iterable', 'array' => [],
                default => $this->createStub($type),
            };
        }

        return new $class(...$arguments);
    }
}
