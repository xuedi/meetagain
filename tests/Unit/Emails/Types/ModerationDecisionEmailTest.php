<?php declare(strict_types=1);

namespace Tests\Unit\Emails\Types;

use App\Emails\Types\ModerationDecisionEmail;
use App\Entity\ModerationReport;
use App\Entity\User;
use App\Enum\EmailType;
use App\Enum\ModerationReportReason;
use App\Enum\ModerationReportStatus;
use App\Service\Config\ConfigService;
use DateTimeImmutable;
use Module\Email\Contract\BlocklistInterface;
use Module\Email\Contract\MailerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mime\Address;
use Symfony\Contracts\Translation\TranslatorInterface;
use Tests\Unit\Emails\SampleFactoryTrait;
use Tests\Unit\Stubs\UserStub;

class ModerationDecisionEmailTest extends TestCase
{
    use SampleFactoryTrait;

    #[DataProvider('provideOutcomes')]
    public function testTheReporterLearnsTheOutcomeButNotTheSanction(ModerationReportStatus $status, string $expected): void
    {
        // Arrange
        $reporter = new UserStub()
            ->setId(1)
            ->setName('Rita')
            ->setEmail('rita@example.org')
            ->setLocale('fr');
        $report = new ModerationReport('comment', 11, ModerationReportReason::Spam, new DateTimeImmutable('2026-10-01'))
            ->setReporter($reporter)
            ->setAuthor(
                new UserStub()
                    ->setId(2)
                    ->setName('Orlando'),
            );
        $report->resolve($status, new User(), new DateTimeImmutable('2026-10-02'), 'Blocked for ads.');
        $emailType = $this->createEmailType();

        // Act
        $messages = $emailType->compose(['report' => $report]);

        // Assert
        static::assertCount(1, $messages);
        $context = $messages[0]->getContext();
        static::assertSame(['name', 'decision', 'reportId', 'lang'], array_keys($context));
        static::assertSame($expected, $context['decision']);
        static::assertSame('fr', $context['lang']);
        static::assertStringNotContainsString('Blocked for ads.', implode("\n", array_map(strval(...), $context)));
        static::assertStringNotContainsString('Orlando', implode("\n", array_map(strval(...), $context)));
        static::assertSame('rita@example.org', $messages[0]->getTo()[0]->getAddress());
        static::assertSame('contact@platform.example.com', $messages[0]->getReplyTo()[0]->getAddress());
    }

    public static function provideOutcomes(): iterable
    {
        yield 'actioned' => [ModerationReportStatus::Actioned, 'moderation_mail.decision_actioned'];
        yield 'dismissed' => [ModerationReportStatus::Dismissed, 'moderation_mail.decision_dismissed'];
    }

    public function testADeletedReporterGetsNoMail(): void
    {
        // Arrange
        $report = new ModerationReport('user', 2, ModerationReportReason::Spam, new DateTimeImmutable('2026-10-01'));
        $emailType = $this->createEmailType();

        // Act
        $messages = $emailType->compose(['report' => $report]);

        // Assert
        static::assertSame([], $messages);
    }

    public function testIdentifier(): void
    {
        // Arrange
        $emailType = $this->createEmailType();

        // Act & Assert
        static::assertSame(EmailType::ModerationDecision->value, $emailType->getIdentifier());
    }

    private function createEmailType(): ModerationDecisionEmail
    {
        $config = $this->createStub(ConfigService::class);
        $config->method('getMailerAddress')->willReturn(new Address('noreply@platform.example.com'));
        $config->method('getReplyAddress')->willReturn(new Address('contact@platform.example.com'));
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        return new ModerationDecisionEmail(
            $this->createStub(BlocklistInterface::class),
            $this->mockSampleFactory(),
            $this->createStub(MailerInterface::class),
            $config,
            $translator,
        );
    }
}
