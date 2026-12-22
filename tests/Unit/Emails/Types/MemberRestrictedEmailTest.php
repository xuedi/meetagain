<?php declare(strict_types=1);

namespace Tests\Unit\Emails\Types;

use App\Emails\Types\MemberRestrictedEmail;
use App\Enum\EmailType;
use App\Service\Config\ConfigService;
use Module\Email\Contract\BlocklistInterface;
use Module\Email\Contract\MailerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mime\Address;
use Tests\Unit\Emails\SampleFactoryTrait;
use Tests\Unit\Stubs\UserStub;

class MemberRestrictedEmailTest extends TestCase
{
    use SampleFactoryTrait;

    public function testTheMemberReadsTheReasonInTheirLanguage(): void
    {
        // Arrange
        $member = new UserStub()
            ->setId(2)
            ->setName('Orlando')
            ->setEmail('orlando@example.org')
            ->setLocale('de');

        // Act
        $messages = $this->createEmailType()->compose(['user' => $member, 'reason' => 'Rude comments']);

        // Assert
        static::assertCount(1, $messages);
        static::assertSame(['name' => 'Orlando', 'reason' => 'Rude comments', 'lang' => 'de'], $messages[0]->getContext());
        static::assertSame('orlando@example.org', $messages[0]->getTo()[0]->getAddress());
    }

    public function testIdentifier(): void
    {
        // Act & Assert
        static::assertSame(EmailType::MemberRestricted->value, $this->createEmailType()->getIdentifier());
    }

    private function createEmailType(): MemberRestrictedEmail
    {
        $config = $this->createStub(ConfigService::class);
        $config->method('getMailerAddress')->willReturn(new Address('noreply@platform.example.com'));

        return new MemberRestrictedEmail(
            $this->createStub(BlocklistInterface::class),
            $this->mockSampleFactory(),
            $this->createStub(MailerInterface::class),
            $config,
        );
    }
}
