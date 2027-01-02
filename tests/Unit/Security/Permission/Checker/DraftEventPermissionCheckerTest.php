<?php declare(strict_types=1);

namespace App\Tests\Unit\Security\Permission\Checker;

use App\Entity\Event;
use App\Enum\EventStatus;
use App\Security\Permission\Attribute\PermissionAttribute as Attr;
use App\Security\Permission\Checker\DraftEventPermissionChecker;
use App\Security\Permission\Context;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;

class DraftEventPermissionCheckerTest extends TestCase
{
    public function testClaimsEventViewForAnEventOrNoSubject(): void
    {
        // Arrange
        $checker = $this->checker(mayUpdate: false);

        // Act & Assert
        self::assertTrue($checker->supports(Attr::EVENT_VIEW, null));
        self::assertTrue($checker->supports(Attr::EVENT_VIEW, $this->event(EventStatus::Draft)));
        self::assertFalse($checker->supports(Attr::EVENT_VIEW, 'not an event'));
        self::assertFalse($checker->supports(Attr::EVENT_UPDATE, $this->event(EventStatus::Draft)));
    }

    /** @return iterable<string, array{EventStatus}> */
    public static function visibleStatusProvider(): iterable
    {
        yield 'published' => [EventStatus::Published];
        yield 'locked' => [EventStatus::Locked];
    }

    #[DataProvider('visibleStatusProvider')]
    public function testAVisibleEventIsGrantedToEveryone(EventStatus $status): void
    {
        // Arrange
        $checker = $this->checker(mayUpdate: false);

        // Act
        $granted = $checker->vote(Attr::EVENT_VIEW, $this->context($this->event($status)));

        // Assert
        self::assertTrue($granted);
    }

    /** @return iterable<string, array{bool, bool}> */
    public static function draftProvider(): iterable
    {
        yield 'may update' => [true, true];
        yield 'may not update' => [false, false];
    }

    #[DataProvider('draftProvider')]
    public function testADraftIsGrantedOnlyToWhoMayManageIt(bool $mayUpdate, bool $expected): void
    {
        // Arrange
        $checker = $this->checker($mayUpdate);

        // Act
        $granted = $checker->vote(Attr::EVENT_VIEW, $this->context($this->event(EventStatus::Draft)));

        // Assert
        self::assertSame($expected, $granted);
    }

    public function testAbstainsWithoutAnEvent(): void
    {
        // Arrange
        $checker = $this->checker(mayUpdate: true);

        // Act
        $granted = $checker->vote(Attr::EVENT_VIEW, $this->context(null));

        // Assert
        self::assertNull($granted);
    }

    private function checker(bool $mayUpdate): DraftEventPermissionChecker
    {
        $security = $this->createStub(Security::class);
        $security->method('isGranted')->willReturnCallback(static fn(string $attribute): bool => $attribute === Attr::EVENT_UPDATE && $mayUpdate);

        return new DraftEventPermissionChecker($security);
    }

    private function event(EventStatus $status): Event
    {
        $event = $this->createStub(Event::class);
        $event->method('getId')->willReturn(7);
        $event->method('getStatus')->willReturn($status);

        return $event;
    }

    private function context(?Event $event): Context
    {
        return new Context(actor: null, subject: $event, isAdmin: false);
    }
}
