<?php declare(strict_types=1);

namespace App\Tests\Unit\Security\Permission\Checker;

use App\Entity\Event;
use App\Entity\User;
use App\Filter\Admin\Event\AdminEventListFilterService;
use App\Security\Permission\Attribute\PermissionAttribute as Attr;
use App\Security\Permission\Checker\AdminRolePermissionChecker;
use App\Security\Permission\Context;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;

#[AllowMockObjectsWithoutExpectations]
class AdminRolePermissionCheckerTest extends TestCase
{
    private Security $security;
    private AdminEventListFilterService $adminEventFilter;
    private AdminRolePermissionChecker $checker;

    protected function setUp(): void
    {
        $this->security = $this->createMock(Security::class);
        $this->adminEventFilter = $this->createMock(AdminEventListFilterService::class);
        $this->checker = new AdminRolePermissionChecker($this->security, $this->adminEventFilter);
    }

    public function testSupportsOrganizerAttribute(): void
    {
        self::assertTrue($this->checker->supports(Attr::CMS_PAGE_UPDATE, null));
        self::assertTrue($this->checker->supports(Attr::EVENT_CREATE, null));
        self::assertTrue($this->checker->supports(Attr::HOST_DELETE, null));
    }

    public function testSupportsAdminAttribute(): void
    {
        self::assertTrue($this->checker->supports(Attr::SYSTEM_LOGS_TASKS_READ, null));
        self::assertTrue($this->checker->supports(Attr::EMAIL_TEMPLATE_UPDATE, null));
        self::assertTrue($this->checker->supports(Attr::MEMBER_DELETE, null));
    }

    public function testRejectsUnknownAttribute(): void
    {
        self::assertFalse($this->checker->supports('unknown.foo', null));
        self::assertFalse($this->checker->supports(Attr::EVENT_RSVP, null));
    }

    public function testAdminAlwaysAllowed(): void
    {
        $ctx = new Context(actor: new User(), subject: null, isAdmin: true);
        self::assertTrue($this->checker->vote(Attr::CMS_PAGE_DELETE, $ctx));
        self::assertTrue($this->checker->vote(Attr::SYSTEM_SETTINGS_UPDATE, $ctx));
    }

    public function testAdminOnlyAttributeDeniesOrganizer(): void
    {
        $this->security->method('isGranted')->willReturn(true);
        $ctx = new Context(actor: new User(), subject: null, isAdmin: false);
        self::assertFalse($this->checker->vote(Attr::SYSTEM_LOGS_TASKS_READ, $ctx));
        self::assertFalse($this->checker->vote(Attr::MEMBER_DELETE, $ctx));
    }

    public function testOrganizerCanPerformOrganizerAttributes(): void
    {
        $this->security->method('isGranted')->willReturn(true);
        $ctx = new Context(actor: new User(), subject: null, isAdmin: false);
        self::assertTrue($this->checker->vote(Attr::CMS_PAGE_UPDATE, $ctx));
        self::assertTrue($this->checker->vote(Attr::EVENT_UPDATE, $ctx));
    }

    public function testNonOrganizerCannotPerformOrganizerAttributes(): void
    {
        $this->security->method('isGranted')->willReturn(false);
        $ctx = new Context(actor: new User(), subject: null, isAdmin: false);
        self::assertFalse($this->checker->vote(Attr::CMS_PAGE_UPDATE, $ctx));
        self::assertFalse($this->checker->vote(Attr::EVENT_DELETE, $ctx));
    }

    /** @return iterable<string, array{string, bool}> */
    public static function eventAnswerProvider(): iterable
    {
        foreach ([Attr::EVENT_UPDATE, Attr::EVENT_CANCEL, Attr::EVENT_ANNOUNCE, Attr::EVENT_DELETE] as $attribute) {
            yield $attribute . ' on an event in scope' => [$attribute, true];
            yield $attribute . ' on an event outside the scope' => [$attribute, false];
        }
    }

    #[DataProvider('eventAnswerProvider')]
    public function testAnOrganizerMayOnlyManageEventsInScope(string $attribute, bool $accessible): void
    {
        // Arrange
        $this->security->method('isGranted')->willReturn(true);
        $this->adminEventFilter->method('isEventAccessible')->willReturnCallback(static fn(int $id): bool => $id === 7 && $accessible);
        $context = new Context(actor: new User(), subject: $this->event(7), isAdmin: false);

        // Act
        $granted = $this->checker->vote($attribute, $context);

        // Assert
        self::assertSame($accessible, $granted);
    }

    public function testAnAdminManagesEventsOutsideTheScope(): void
    {
        // Arrange
        $this->adminEventFilter->method('isEventAccessible')->willReturn(false);
        $context = new Context(actor: new User(), subject: $this->event(7), isAdmin: true);

        // Act
        $granted = $this->checker->vote(Attr::EVENT_UPDATE, $context);

        // Assert
        self::assertTrue($granted);
    }

    public function testAnUnsavedEventIsNotAskedForItsScope(): void
    {
        // Arrange
        $this->security->method('isGranted')->willReturn(true);
        $this->adminEventFilter->expects(self::never())->method('isEventAccessible');
        $context = new Context(actor: new User(), subject: new Event(), isAdmin: false);

        // Act
        $granted = $this->checker->vote(Attr::EVENT_CREATE, $context);

        // Assert
        self::assertTrue($granted);
    }

    public function testSupportsSecurityAttributes(): void
    {
        self::assertTrue($this->checker->supports(Attr::SYSTEM_SECURITY_INCIDENTS_READ, null));
        self::assertTrue($this->checker->supports(Attr::SYSTEM_SECURITY_ACCESS_DENIED_READ, null));
        self::assertTrue($this->checker->supports(Attr::SYSTEM_SECURITY_RATE_LIMITING_READ, null));
    }

    public function testSecurityAttributesAdminAllowed(): void
    {
        $ctx = new Context(actor: new User(), subject: null, isAdmin: true);
        self::assertTrue($this->checker->vote(Attr::SYSTEM_SECURITY_INCIDENTS_READ, $ctx));
        self::assertTrue($this->checker->vote(Attr::SYSTEM_SECURITY_ACCESS_DENIED_READ, $ctx));
        self::assertTrue($this->checker->vote(Attr::SYSTEM_SECURITY_RATE_LIMITING_READ, $ctx));
    }

    public function testSecurityAttributesNonAdminDenied(): void
    {
        $this->security->method('isGranted')->willReturn(true);
        $ctx = new Context(actor: new User(), subject: null, isAdmin: false);
        self::assertFalse($this->checker->vote(Attr::SYSTEM_SECURITY_INCIDENTS_READ, $ctx));
        self::assertFalse($this->checker->vote(Attr::SYSTEM_SECURITY_ACCESS_DENIED_READ, $ctx));
        self::assertFalse($this->checker->vote(Attr::SYSTEM_SECURITY_RATE_LIMITING_READ, $ctx));
    }

    private function event(int $id): Event
    {
        $event = $this->createStub(Event::class);
        $event->method('getId')->willReturn($id);

        return $event;
    }
}
