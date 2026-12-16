<?php declare(strict_types=1);

namespace Tests\Unit\Service\Activity\Messages;

use App\Activity\MessageInterface;
use App\Activity\Messages\AdminEventAnnounced;
use App\Service\Media\ImageHtmlRenderer;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Translation\IdentityTranslator;

class AdminEventAnnouncedTest extends TestCase
{
    public function testRendersTheEventAndTheRecipientCount(): void
    {
        // Arrange
        $subject = new AdminEventAnnounced();
        $subject->injectServices($this->router(), $this->images(), new IdentityTranslator(), ['event_id' => 42, 'recipients' => 17], [], [42 => 'Open Mat']);

        // Act
        $text = $subject->render();

        // Assert
        static::assertInstanceOf(MessageInterface::class, $subject->validate());
        static::assertSame('profile_social.activity_admin_event_announced', $text);
    }

    public function testRendersADeletedEventGracefully(): void
    {
        // Arrange
        $subject = new AdminEventAnnounced();
        $subject->injectServices($this->router(), $this->images(), new IdentityTranslator(), ['event_id' => 99, 'recipients' => 3], [], []);

        // Act
        $text = $subject->render();

        // Assert
        static::assertSame('profile_social.activity_admin_event_announced_deleted', $text);
    }

    public function testCanCatchAMissingRecipientCount(): void
    {
        // Arrange
        $this->expectExceptionObject(new InvalidArgumentException("Missing 'recipients' in meta in core.admin_event_announced"));
        $subject = new AdminEventAnnounced();
        $subject->injectServices($this->router(), $this->images(), new IdentityTranslator(), ['event_id' => 42]);

        // Act
        $subject->validate();
    }

    private function router(): RouterInterface
    {
        return $this->createStub(RouterInterface::class);
    }

    private function images(): ImageHtmlRenderer
    {
        return $this->createStub(ImageHtmlRenderer::class);
    }
}
