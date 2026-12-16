<?php declare(strict_types=1);

namespace Tests\Unit\Emails\Types;

use App\Emails\Types\EventCommentDigestEmail;
use App\Entity\Comment;
use App\Entity\Event;
use App\Entity\User;
use App\Enum\EventStatus;
use App\Repository\CommentRepository;
use App\Repository\EventRepository;
use App\Service\AppStateService;
use App\Service\Config\ConfigService;
use DateTimeImmutable;
use Module\Email\Contract\BlocklistInterface;
use Module\Email\Contract\DueContext;
use Module\Email\Contract\MailerInterface;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Tests\Unit\Emails\SampleFactoryTrait;

final class EventCommentDigestEmailTest extends TestCase
{
    use SampleFactoryTrait;

    private const string NOW = '2026-12-16 12:00';

    /** @var array<string, string> */
    private array $state = [];

    public function testTheFirstRunOnlyRecordsTheHighestCommentId(): void
    {
        // Arrange
        $comments = $this->createMock(CommentRepository::class);
        $comments->method('findHighestId')->willReturn(41);
        $comments->expects(self::never())->method('findNewForTargetType');

        // Act
        $contexts = $this->email($comments)->getDueContexts(new DateTimeImmutable(self::NOW));

        // Assert
        self::assertSame([], $contexts);
        self::assertSame('41', $this->state[EventCommentDigestEmail::STATE_KEY_WATERMARK]);
    }

    public function testOnlyCommentsPastTheDelayAndTheWatermarkAreAskedFor(): void
    {
        // Arrange
        $this->state[EventCommentDigestEmail::STATE_KEY_WATERMARK] = '7';
        $comments = $this->createMock(CommentRepository::class);
        $comments
            ->expects(self::once())
            ->method('findNewForTargetType')
            ->with('event', 7, new DateTimeImmutable('2026-12-16 11:30'), self::anything())
            ->willReturn([]);

        // Act
        $this->email($comments)->getDueContexts(new DateTimeImmutable(self::NOW));

        // Assert
    }

    public function testTheCommentsOfOneEventBecomeOneContextForTheAttendeesWhoDidNotWrite(): void
    {
        // Arrange
        $writer = $this->user(1);
        $reader = $this->user(2);
        $event = $this->event(5, [$writer, $reader]);
        $this->state[EventCommentDigestEmail::STATE_KEY_WATERMARK] = '0';

        // Act
        $contexts = $this->email($this->comments([$this->comment(10, 5, $writer), $this->comment(11, 5, $writer)]), [$event])->getDueContexts(
            new DateTimeImmutable(self::NOW),
        );

        // Assert
        self::assertCount(1, $contexts);
        self::assertSame([$reader], $contexts[0]->potentialRecipients);
        self::assertCount(2, $contexts[0]->data['comments']);
        self::assertSame(11, $contexts[0]->data['lastId']);
    }

    public function testACommentTheOrganizerAlreadySentIsSkipped(): void
    {
        // Arrange
        $writer = $this->user(1);
        $event = $this->event(5, [$writer, $this->user(2)]);
        $sent = $this->comment(10, 5, $writer);
        $sent->setNotifiedAt(new DateTimeImmutable('2026-12-16 10:00'));
        $this->state[EventCommentDigestEmail::STATE_KEY_WATERMARK] = '0';

        // Act
        $contexts = $this->email($this->comments([$sent]), [$event])->getDueContexts(new DateTimeImmutable(self::NOW));

        // Assert
        self::assertSame([], $contexts);
        self::assertSame('10', $this->state[EventCommentDigestEmail::STATE_KEY_WATERMARK]);
    }

    public function testAnEventThatAlreadyStartedIsSkipped(): void
    {
        // Arrange
        $writer = $this->user(1);
        $event = $this->event(5, [$writer, $this->user(2)], start: '2026-12-16 11:00');
        $this->state[EventCommentDigestEmail::STATE_KEY_WATERMARK] = '0';

        // Act
        $contexts = $this->email($this->comments([$this->comment(10, 5, $writer)]), [$event])->getDueContexts(new DateTimeImmutable(self::NOW));

        // Assert
        self::assertSame([], $contexts);
    }

    public function testMarkingAContextSentMovesTheWatermarkForwardOnly(): void
    {
        // Arrange
        $this->state[EventCommentDigestEmail::STATE_KEY_WATERMARK] = '20';
        $email = $this->email($this->createStub(CommentRepository::class));

        // Act
        $email->markContextSent(new DueContext(['lastId' => 15], []));
        $afterOlder = $this->state[EventCommentDigestEmail::STATE_KEY_WATERMARK];
        $email->markContextSent(new DueContext(['lastId' => 25], []));

        // Assert
        self::assertSame('20', $afterOlder);
        self::assertSame('25', $this->state[EventCommentDigestEmail::STATE_KEY_WATERMARK]);
    }

    /**
     * @param list<Event> $events
     */
    private function email(CommentRepository $comments, array $events = []): EventCommentDigestEmail
    {
        $eventRepo = $this->createStub(EventRepository::class);
        $eventRepo->method('findByIds')->willReturn($events);
        $appState = $this->createStub(AppStateService::class);
        $appState->method('get')->willReturnCallback(fn(string $key): ?string => $this->state[$key] ?? null);
        $appState
            ->method('set')
            ->willReturnCallback(function (string $key, string $value): void {
                $this->state[$key] = $value;
            });

        return new EventCommentDigestEmail(
            $this->createStub(BlocklistInterface::class),
            $this->mockSampleFactory(),
            $this->createStub(MailerInterface::class),
            $this->createStub(ConfigService::class),
            $comments,
            $eventRepo,
            $appState,
        );
    }

    /** @param list<Comment> $found */
    private function comments(array $found): CommentRepository
    {
        $comments = $this->createStub(CommentRepository::class);
        $comments->method('findNewForTargetType')->willReturn($found);

        return $comments;
    }

    private function comment(int $id, int $eventId, User $author): Comment
    {
        $comment = new Comment();
        new ReflectionProperty(Comment::class, 'id')->setValue($comment, $id);
        $comment->setTargetType('event');
        $comment->setTargetId($eventId);
        $comment->setUser($author);
        $comment->setContent('Moved inside because of the rain.');

        return $comment;
    }

    /** @param list<User> $attendees */
    private function event(int $id, array $attendees, string $start = '2026-12-20 18:00'): Event
    {
        $event = new Event();
        new ReflectionProperty(Event::class, 'id')->setValue($event, $id);
        $event->setStart(new DateTimeImmutable($start));
        $event->setStatus(EventStatus::Published);
        foreach ($attendees as $attendee) {
            $event->addRsvp($attendee);
        }

        return $event;
    }

    private function user(int $id): User
    {
        $user = new User();
        new ReflectionProperty(User::class, 'id')->setValue($user, $id);

        return $user;
    }
}
