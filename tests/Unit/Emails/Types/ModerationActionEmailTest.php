<?php declare(strict_types=1);

namespace Tests\Unit\Emails\Types;

use App\Emails\Types\ModerationActionEmail;
use App\Enum\EmailType;
use App\Service\Config\ConfigService;
use DateTimeImmutable;
use Module\Email\Contract\BlocklistInterface;
use Module\Email\Contract\DateText;
use Module\Email\Contract\MailerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mime\Address;
use Symfony\Contracts\Translation\TranslatorInterface;
use Tests\Unit\Emails\SampleFactoryTrait;
use Tests\Unit\Stubs\UserStub;

class ModerationActionEmailTest extends TestCase
{
    use SampleFactoryTrait;

    public function testTheReasonsGoToTheAuthorWithTheReplyAddress(): void
    {
        // Arrange
        $author = new UserStub()
            ->setId(2)
            ->setName('Orlando')
            ->setEmail('orlando@example.org')
            ->setLocale('de');
        $emailType = $this->createEmailType();

        // Act
        $messages = $emailType->compose([
            'recipient' => $author,
            'measure' => ModerationActionEmail::MEASURE_BLOCKED,
            'reasons' => ['report.subject_reason_spam', 'report.subject_reason_spam'],
            'note' => 'Ads in every comment.',
        ]);

        // Assert
        static::assertCount(1, $messages);
        $context = $messages[0]->getContext();
        static::assertSame(['name', 'measure', 'reason', 'facts', 'lang'], array_keys($context));
        static::assertSame(ModerationActionEmail::MEASURE_BLOCKED, $context['measure']);
        static::assertSame('report.subject_reason_spam', $context['reason']);
        static::assertSame('Ads in every comment.', $context['facts']);
        static::assertSame('de', $context['lang']);
        static::assertSame('orlando@example.org', $messages[0]->getTo()[0]->getAddress());
        static::assertSame('contact@platform.example.com', $messages[0]->getReplyTo()[0]->getAddress());
    }

    public function testASuspensionCarriesItsEndAsADate(): void
    {
        // Arrange
        $emailType = $this->createEmailType();

        // Act
        $messages = $emailType->compose([
            'recipient' => new UserStub()
                ->setId(2)
                ->setEmail('orlando@example.org'),
            'measure' => ModerationActionEmail::MEASURE_SUSPENDED,
            'until' => new DateTimeImmutable('2026-10-16 12:00'),
            'reasons' => ['report.subject_reason_spam'],
            'note' => 'First offence.',
        ]);

        // Assert
        static::assertInstanceOf(DateText::class, $messages[0]->getContext()['measure']);
    }

    public function testWithoutANoteTheFactsComeFromTheirKey(): void
    {
        // Arrange
        $emailType = $this->createEmailType();

        // Act
        $messages = $emailType->compose([
            'recipient' => new UserStub()
                ->setId(2)
                ->setEmail('orlando@example.org'),
            'measure' => ModerationActionEmail::MEASURE_ITEM_REMOVED,
            'measureParams' => ['%item%' => 'Jasmine'],
            'reasons' => ['item_report.reason_copyright'],
            'factsKey' => ModerationActionEmail::FACTS_ITEM_REMOVED,
        ]);

        // Assert
        static::assertSame(ModerationActionEmail::FACTS_ITEM_REMOVED, $messages[0]->getContext()['facts']);
    }

    public function testADeletedAuthorGetsNoMail(): void
    {
        // Arrange
        $emailType = $this->createEmailType();

        // Act
        $messages = $emailType->compose(['recipient' => null, 'measure' => ModerationActionEmail::MEASURE_REMOVED, 'reasons' => [], 'note' => 'x']);

        // Assert
        static::assertSame([], $messages);
    }

    public function testIdentifier(): void
    {
        // Arrange
        $emailType = $this->createEmailType();

        // Act & Assert
        static::assertSame(EmailType::ModerationAction->value, $emailType->getIdentifier());
    }

    private function createEmailType(): ModerationActionEmail
    {
        $config = $this->createStub(ConfigService::class);
        $config->method('getMailerAddress')->willReturn(new Address('noreply@platform.example.com'));
        $config->method('getReplyAddress')->willReturn(new Address('contact@platform.example.com'));
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        return new ModerationActionEmail(
            $this->createStub(BlocklistInterface::class),
            $this->mockSampleFactory(),
            $this->createStub(MailerInterface::class),
            $config,
            $translator,
        );
    }
}
