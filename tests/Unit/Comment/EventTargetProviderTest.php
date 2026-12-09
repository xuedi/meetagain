<?php declare(strict_types=1);

namespace Tests\Unit\Comment;

use App\Activity\ActivityService;
use App\Activity\Messages\CommentedOnEvent;
use App\Comment\EventTargetProvider;
use App\Entity\Event;
use App\Entity\User;
use App\Repository\EventRepository;
use App\Repository\UserRepository;
use App\Security\Permission\Attribute\PermissionAttribute;
use App\Service\Event\AttendeeUpdateNotifier;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class EventTargetProviderTest extends TestCase
{
    public function testReturnUrlPointsAtTheEventDetailPage(): void
    {
        // Arrange
        $urlGenerator = $this->createMock(UrlGeneratorInterface::class);
        $urlGenerator->expects(self::once())->method('generate')->with('app_event_details', ['id' => 7])->willReturn('/en/event/7');
        $provider = $this->makeProvider(event: new Event(), urlGenerator: $urlGenerator);

        // Act + Assert
        self::assertSame('/en/event/7', $provider->getReturnUrl(7));
    }

    public function testReturnUrlIsNullForAMissingEvent(): void
    {
        // Arrange
        $provider = $this->makeProvider(event: null);

        // Act + Assert
        self::assertNull($provider->getReturnUrl(7));
    }

    public function testCanCommentDelegatesToThePermissionAttribute(): void
    {
        // Arrange
        $event = new Event();
        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker->expects(self::once())->method('isGranted')->with(PermissionAttribute::EVENT_COMMENT_CREATE, $event)->willReturn(true);
        $provider = $this->makeProvider(event: $event, authorizationChecker: $authorizationChecker);

        // Act + Assert
        self::assertTrue($provider->canComment(7));
    }

    public function testCanCommentIsFalseForAMissingEvent(): void
    {
        // Arrange
        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker->expects(self::never())->method('isGranted');
        $provider = $this->makeProvider(event: null, authorizationChecker: $authorizationChecker);

        // Act + Assert
        self::assertFalse($provider->canComment(7));
    }

    public function testCreationIsLoggedAsActivity(): void
    {
        // Arrange
        $user = new User();
        $activityService = $this->createMock(ActivityService::class);
        $activityService->expects(self::once())->method('log')->with(CommentedOnEvent::TYPE, $user, ['event_id' => 7]);
        $provider = $this->makeProvider(event: new Event(), activityService: $activityService, author: $user);

        // Act
        $provider->onCommentCreated(7, 3);
    }

    public function testCanSendDelegatesToTheEventUpdatePermission(): void
    {
        // Arrange
        $event = new Event();
        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker->expects(self::once())->method('isGranted')->with(PermissionAttribute::EVENT_UPDATE, $event)->willReturn(true);
        $provider = $this->makeProvider(event: $event, authorizationChecker: $authorizationChecker);

        // Act + Assert
        self::assertTrue($provider->canSend(7));
    }

    public function testSendHandsTheCommentToTheAttendeeNotifierUnderItsAuthor(): void
    {
        // Arrange
        $event = new Event();
        $author = new User();
        $notifier = $this->createMock(AttendeeUpdateNotifier::class);
        $notifier->expects(self::once())->method('sendComment')->with($event, $author, 'Moved inside.')->willReturn(4);
        $provider = $this->makeProvider(event: $event, author: $author, notifier: $notifier);

        // Act
        $sent = $provider->send(7, 3, 'Moved inside.');

        // Assert
        self::assertSame(4, $sent);
    }

    public function testSendReachesNobodyForAMissingEvent(): void
    {
        // Arrange
        $notifier = $this->createMock(AttendeeUpdateNotifier::class);
        $notifier->expects(self::never())->method('sendComment');
        $provider = $this->makeProvider(event: null, notifier: $notifier);

        // Act + Assert
        self::assertSame(0, $provider->send(7, 3, 'Moved inside.'));
        self::assertSame(0, $provider->countRecipients(7, 3));
    }

    private function makeProvider(
        ?Event $event,
        ?AuthorizationCheckerInterface $authorizationChecker = null,
        ?UrlGeneratorInterface $urlGenerator = null,
        ?ActivityService $activityService = null,
        User $author = new User(),
        ?AttendeeUpdateNotifier $notifier = null,
    ): EventTargetProvider {
        $events = $this->createStub(EventRepository::class);
        $events->method('find')->willReturn($event);

        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getReference')->willReturn($author);

        $users = $this->createStub(UserRepository::class);
        $users->method('find')->willReturn($author);

        return new EventTargetProvider(
            $events,
            $users,
            $authorizationChecker ?? $this->createStub(AuthorizationCheckerInterface::class),
            $urlGenerator ?? $this->createStub(UrlGeneratorInterface::class),
            $activityService ?? $this->createStub(ActivityService::class),
            $em,
            $notifier ?? $this->createStub(AttendeeUpdateNotifier::class),
            $this->createStub(TranslatorInterface::class),
        );
    }
}
