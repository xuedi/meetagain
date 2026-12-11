<?php declare(strict_types=1);

namespace Tests\Unit\Comment;

use App\Comment\AttachableTargetInterface;
use App\Comment\AttachmentService;
use App\Comment\CommentService;
use App\Comment\InvalidContentException;
use App\Comment\SendableTargetInterface;
use App\Comment\TargetProviderInterface;
use App\Comment\TargetRegistry;
use App\Entity\Comment;
use App\Entity\User;
use App\Enum\UserRole;
use App\Repository\CommentRepository;
use App\Service\Security\ContentSanitizer;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class CommentServiceTest extends TestCase
{
    public function testCreateStripsMarkupAndPersists(): void
    {
        // Arrange
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('persist');
        $em->expects(self::once())->method('flush');
        $service = $this->makeService($em);

        // Act
        $comment = $service->create('event', 42, $this->makeUser(1), '  <script>alert(1)</script>Nice <b>meetup</b>  ');

        // Assert
        self::assertSame('event', $comment->getTargetType());
        self::assertSame(42, $comment->getTargetId());
        self::assertSame('Nice meetup', $comment->getContent());
        self::assertNotNull($comment->getCreatedAt());
    }

    public static function rejectedContentProvider(): iterable
    {
        yield 'blank input' => ['   ', InvalidContentException::REASON_EMPTY];
        yield 'markup with no text' => ['<script>alert(1)</script>', InvalidContentException::REASON_EMPTY];
        yield 'over the length cap' => [str_repeat('x', Comment::MAX_CONTENT_LENGTH + 1), InvalidContentException::REASON_TOO_LONG];
    }

    #[DataProvider('rejectedContentProvider')]
    public function testCreateRejectsInvalidContent(string $content, string $expectedReason): void
    {
        // Arrange
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::never())->method('persist');
        $service = $this->makeService($em);

        // Act + Assert
        try {
            $service->create('event', 42, $this->makeUser(1), $content);
            self::fail('Expected InvalidContentException.');
        } catch (InvalidContentException $exception) {
            self::assertSame($expectedReason, $exception->reason);
        }
    }

    public function testCreateFiresProviderHook(): void
    {
        // Arrange
        $provider = $this->createMock(TargetProviderInterface::class);
        $provider->method('getTypeKey')->willReturn('event');
        $provider->expects(self::once())->method('onCommentCreated')->with(42, 1);
        $service = $this->makeService($this->createStub(EntityManagerInterface::class), $provider);

        // Act
        $service->create('event', 42, $this->makeUser(1), 'Hello');
    }

    public function testCreateWithoutProviderSkipsHook(): void
    {
        // Arrange
        $provider = $this->createMock(TargetProviderInterface::class);
        $provider->method('getTypeKey')->willReturn('event');
        $provider->expects(self::never())->method('onCommentCreated');
        $service = $this->makeService($this->createStub(EntityManagerInterface::class), $provider);

        // Act
        $service->create('photo', 42, $this->makeUser(1), 'Hello');
    }

    public static function unreadProvider(): iterable
    {
        yield 'empty thread' => [[], false];
        yield 'last word is the viewer\'s' => [[[1, '-1 hour'], [2, '-2 hours']], false];
        yield 'viewer never wrote' => [[[2, '-1 hour']], true];
        yield 'viewer wrote before the latest' => [[[2, '-1 hour'], [1, '-2 hours']], true];
    }

    /**
     * @param list<array{int, string}> $thread
     */
    #[DataProvider('unreadProvider')]
    public function testIsUnreadBy(array $thread, bool $expected): void
    {
        // Arrange
        $comments = array_map(function (array $row): Comment {
            $comment = new Comment();
            $comment->setUser($this->makeUser($row[0]));
            $comment->setCreatedAt(new DateTimeImmutable($row[1]));

            return $comment;
        }, $thread);
        $repository = $this->createStub(CommentRepository::class);
        $repository->method('findForTarget')->willReturn($comments);
        $service = $this->makeService($this->createStub(EntityManagerInterface::class), repository: $repository);

        // Act
        $result = $service->isUnreadBy('circulation_handover', 7, 1);

        // Assert
        self::assertSame($expected, $result);
    }

    public static function deletePermissionProvider(): iterable
    {
        yield 'owner may delete' => [1, UserRole::User, true];
        yield 'stranger may not delete' => [2, UserRole::User, false];
        yield 'admin may delete anything' => [2, UserRole::Admin, true];
    }

    #[DataProvider('deletePermissionProvider')]
    public function testCanDelete(int $actorId, UserRole $role, bool $expected): void
    {
        // Arrange
        $service = $this->makeService($this->createStub(EntityManagerInterface::class));
        $comment = new Comment();
        $comment->setUser($this->makeUser(1));
        $actor = $this->makeUser($actorId);
        $actor->setRole($role);

        // Act
        $result = $service->canDelete($comment, $actor);

        // Assert
        self::assertSame($expected, $result);
    }

    public function testCanDeleteRefusesStrangerOnAuthorlessComment(): void
    {
        // Arrange
        $service = $this->makeService($this->createStub(EntityManagerInterface::class));

        // Act
        $result = $service->canDelete(new Comment(), $this->makeUser(1));

        // Assert
        self::assertFalse($result);
    }

    public function testDeleteAllForClearsTheTargetWithoutHydratingAuthors(): void
    {
        // Arrange
        $repository = $this->createMock(CommentRepository::class);
        $repository->expects(self::once())->method('deleteForTarget')->with('event', 42)->willReturn(2);
        $repository->expects(self::never())->method('findForTarget');
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::never())->method('remove');
        $em->expects(self::never())->method('flush');
        $service = $this->makeService($em, repository: $repository);

        // Act
        $service->deleteAllFor('event', 42);
    }

    public function testNotifySendsTheOwnCommentOnceAndStampsIt(): void
    {
        // Arrange
        $target = $this->sendableTarget(canSend: true, recipients: 3);
        $target->expects(self::once())->method('send')->with(42, 1, 'Moved inside.')->willReturn(3);
        $service = $this->makeService($this->createStub(EntityManagerInterface::class), $target);
        $author = $this->makeUser(1);
        $comment = $this->makeComment($author);

        // Act
        $first = $service->notify($comment, $author);
        $second = $service->notify($comment, $author);

        // Assert
        self::assertSame(3, $first);
        self::assertSame(0, $second);
        self::assertNotNull($comment->getNotifiedAt());
    }

    /**
     * @return iterable<string, array{0: int, 1: bool, 2: int}>
     */
    public static function refusedNotifyProvider(): iterable
    {
        yield 'someone else\'s comment' => [2, true, 3];
        yield 'the visitor may not send' => [1, false, 3];
        yield 'nobody would receive it' => [1, true, 0];
    }

    #[DataProvider('refusedNotifyProvider')]
    public function testNotifyIsRefused(int $senderId, bool $canSend, int $recipients): void
    {
        // Arrange
        $target = $this->sendableTarget(canSend: $canSend, recipients: $recipients);
        $target->expects(self::never())->method('send');
        $service = $this->makeService($this->createStub(EntityManagerInterface::class), $target);
        $comment = $this->makeComment($this->makeUser(1));

        // Act
        $sent = $service->notify($comment, $this->makeUser($senderId));

        // Assert
        self::assertSame(0, $sent);
        self::assertNull($comment->getNotifiedAt());
    }

    public function testNotifyIsRefusedOnATargetWithoutTheOptIn(): void
    {
        // Arrange
        $provider = $this->createStub(TargetProviderInterface::class);
        $provider->method('getTypeKey')->willReturn('event');
        $service = $this->makeService($this->createStub(EntityManagerInterface::class), $provider);
        $author = $this->makeUser(1);
        $comment = $this->makeComment($author);

        // Act
        $sent = $service->notify($comment, $author);

        // Assert
        self::assertSame(0, $sent);
        self::assertNull($comment->getNotifiedAt());
    }

    public static function optionalTextProvider(): iterable
    {
        yield 'attachable target, file, no text' => [true, 1, '', null];
        yield 'attachable target, no file, no text' => [true, 0, '', InvalidContentException::REASON_EMPTY];
        yield 'plain target, no text' => [false, 0, '', InvalidContentException::REASON_EMPTY];
        yield 'plain target, a file' => [false, 1, 'Look', InvalidContentException::REASON_FILE_COUNT];
    }

    #[DataProvider('optionalTextProvider')]
    public function testTextIsOptionalOnlyOnAnAttachableTargetWithAFile(bool $attachable, int $files, string $content, ?string $expectedReason): void
    {
        // Arrange
        $provider = $attachable ? $this->attachableTarget() : null;
        $service = $this->makeService($this->createStub(EntityManagerInterface::class), $provider);
        $uploads = array_fill(0, $files, $this->upload());

        // Act
        $reason = null;
        try {
            $service->create('topic', 7, $this->makeUser(1), $content, $uploads);
        } catch (InvalidContentException $exception) {
            $reason = $exception->reason;
        }

        // Assert
        self::assertSame($expectedReason, $reason);
    }

    public function testOnlyTheAuthorMayEdit(): void
    {
        // Arrange
        $service = $this->makeService($this->createStub(EntityManagerInterface::class));
        $author = $this->makeUser(1);
        $admin = $this->makeUser(2);
        $admin->setRole(UserRole::Admin);
        $comment = $this->makeComment($author);

        // Act
        $authorMay = $service->canEdit($comment, $author);
        $adminMay = $service->canEdit($comment, $admin);

        // Assert
        self::assertTrue($authorMay);
        self::assertFalse($adminMay);
    }

    public function testAnEditOfASentCommentKeepsItsSentMarkerAndSendsNothing(): void
    {
        // Arrange
        $target = $this->sendableTarget(true, 3);
        $target->expects(self::never())->method('send');
        $target->expects(self::never())->method('onCommentCreated');
        $service = $this->makeService($this->createStub(EntityManagerInterface::class), $target);
        $comment = $this->makeComment($this->makeUser(1));
        $sentAt = new DateTimeImmutable('2026-01-01 10:00');
        $comment->setNotifiedAt($sentAt);

        // Act
        $service->edit($comment, 'Moved inside, room 2.');

        // Assert
        self::assertSame('Moved inside, room 2.', $comment->getContent());
        self::assertSame($sentAt, $comment->getNotifiedAt());
        self::assertNotNull($comment->getEditedAt());
    }

    public function testAnEditRunsTheSameContentRules(): void
    {
        // Arrange
        $service = $this->makeService($this->createStub(EntityManagerInterface::class));
        $comment = $this->makeComment($this->makeUser(1));

        // Act + Assert
        $this->expectException(InvalidContentException::class);
        $service->edit($comment, '   ');
    }

    private function attachableTarget(): TargetProviderInterface&AttachableTargetInterface
    {
        $target = $this->createStubForIntersectionOfInterfaces([TargetProviderInterface::class, AttachableTargetInterface::class]);
        $target->method('getTypeKey')->willReturn('topic');
        $target->method('isTextOptional')->willReturn(true);

        return $target;
    }

    private function upload(): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'upload');
        file_put_contents($path, '%PDF-1.4');

        return new UploadedFile($path, 'notes.pdf', 'application/pdf', null, true);
    }

    private function sendableTarget(bool $canSend, int $recipients): MockObject&TargetProviderInterface&SendableTargetInterface
    {
        $target = $this->createMockForIntersectionOfInterfaces([TargetProviderInterface::class, SendableTargetInterface::class]);
        $target->method('getTypeKey')->willReturn('event');
        $target->method('canSend')->willReturn($canSend);
        $target->method('countRecipients')->willReturn($recipients);

        return $target;
    }

    private function makeComment(User $author): Comment
    {
        $comment = new Comment();
        $comment->setTargetType('event');
        $comment->setTargetId(42);
        $comment->setUser($author);
        $comment->setContent('Moved inside.');
        $comment->setCreatedAt(new DateTimeImmutable());

        return $comment;
    }

    private function makeService(EntityManagerInterface $em, ?TargetProviderInterface $provider = null, ?CommentRepository $repository = null): CommentService
    {
        $config = new HtmlSanitizerConfig()->allowSafeElements();

        return new CommentService(
            $repository ?? $this->createStub(CommentRepository::class),
            $em,
            new ContentSanitizer(new HtmlSanitizer($config), new HtmlSanitizer($config)),
            new TargetRegistry($provider === null ? [] : [$provider]),
            $this->createStub(AttachmentService::class),
        );
    }

    private function makeUser(int $id): User
    {
        $user = new User();
        new ReflectionProperty(User::class, 'id')->setValue($user, $id);

        return $user;
    }
}
