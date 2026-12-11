<?php declare(strict_types=1);

namespace Tests\Unit\Service\TownHall;

use App\Emails\Types\TopicReplyEmail;
use App\Entity\Topic;
use App\Entity\User;
use App\Repository\CommentRepository;
use App\Repository\TopicUnsubscribeRepository;
use App\Repository\UserRepository;
use App\Service\TownHall\AccessService;
use App\Service\TownHall\ReplyNotifier;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\Clock\MockClock;

class ReplyNotifierTest extends TestCase
{
    private const int CREATOR = 1;
    private const int ANNA = 2;
    private const int BEN = 3;
    private const int CARA = 4;

    public static function recipientProvider(): iterable
    {
        yield 'the creator hears of the first reply' => [[[self::ANNA, '10:00']], self::ANNA, [], [self::CREATOR]];
        yield 'the replier never hears of their own reply' => [[[self::CREATOR, '09:30'], [self::ANNA, '10:00']], self::ANNA, [], [self::CREATOR]];
        yield 'a second unanswered reply mails nobody again' => [
            [[self::ANNA, '10:00'], [self::BEN, '11:00']],
            self::BEN,
            [],
            [self::ANNA],
        ];
        yield 'answering resets the count' => [
            [[self::ANNA, '10:00'], [self::CREATOR, '10:30'], [self::BEN, '11:00']],
            self::BEN,
            [],
            [self::CREATOR],
        ];
        yield 'an unsubscribed participant is left out' => [
            [[self::ANNA, '10:00'], [self::CREATOR, '10:30'], [self::CARA, '10:45'], [self::BEN, '11:00']],
            self::BEN,
            [self::CREATOR],
            [self::CARA],
        ];
    }

    /**
     * @param list<array{0: int, 1: string}> $thread
     * @param list<int> $unsubscribed
     * @param list<int> $expected
     */
    #[DataProvider('recipientProvider')]
    public function testOnlyParticipantsWithoutAnUnansweredReplyAreMailed(array $thread, int $replier, array $unsubscribed, array $expected): void
    {
        // Arrange
        $notifier = $this->makeNotifier($thread, $unsubscribed);

        // Act
        $recipients = $notifier->recipientIds($this->topic(), $replier);

        // Assert
        sort($recipients);
        sort($expected);
        self::assertSame($expected, $recipients);
    }

    public function testTheMailCarriesNoCommentText(): void
    {
        // Arrange
        $email = $this->createMock(TopicReplyEmail::class);
        $email->method('guardCheck')->willReturn(true);
        $email
            ->expects(self::once())
            ->method('send')
            ->with(self::callback(static function (array $context): bool {
                $keys = array_keys($context);
                sort($keys);

                return $keys === ['authorName', 'topic', 'unsubscribePath', 'user'];
            }))
            ->willReturn(1);
        $notifier = $this->makeNotifier([[self::ANNA, '10:00']], [], $email);

        // Act
        $sent = $notifier->notify($this->topic(), $this->user(self::ANNA));

        // Assert
        self::assertSame(1, $sent);
    }

    public function testTheUnsubscribeTokenIsBoundToMemberAndTopic(): void
    {
        // Arrange
        $captured = [];
        $email = $this->createStub(TopicReplyEmail::class);
        $email->method('guardCheck')->willReturn(true);
        $email
            ->method('send')
            ->willReturnCallback(static function (array $context) use (&$captured): int {
                $captured[] = $context['unsubscribePath'];

                return 1;
            });
        $notifier = $this->makeNotifier([[self::ANNA, '10:00']], [], $email);
        $notifier->notify($this->topic(), $this->user(self::ANNA));
        $token = (string) substr((string) $captured[0], strrpos((string) $captured[0], '/') + 1);

        // Act
        $valid = $notifier->isValidToken(self::CREATOR, 9, $token);
        $otherMember = $notifier->isValidToken(self::BEN, 9, $token);
        $otherTopic = $notifier->isValidToken(self::CREATOR, 10, $token);

        // Assert
        self::assertTrue($valid);
        self::assertFalse($otherMember);
        self::assertFalse($otherTopic);
    }

    /**
     * @param list<array{0: int, 1: string}> $thread
     * @param list<int> $unsubscribed
     */
    private function makeNotifier(array $thread, array $unsubscribed, ?TopicReplyEmail $email = null): ReplyNotifier
    {
        $timeline = [];
        foreach ($thread as [$userId, $time]) {
            $timeline[] = ['userId' => $userId, 'createdAt' => new DateTimeImmutable('2026-05-04 ' . $time)];
        }
        $comments = $this->createStub(CommentRepository::class);
        $comments->method('findAuthorTimeline')->willReturn($timeline);
        $unsubscribes = $this->createStub(TopicUnsubscribeRepository::class);
        $unsubscribes->method('findUserIdsForTopic')->willReturn($unsubscribed);
        $users = $this->createStub(UserRepository::class);
        $users->method('find')->willReturnCallback(fn(mixed $id): User => $this->user((int) $id));
        $access = $this->createStub(AccessService::class);
        $access->method('canAccess')->willReturn(true);

        return new ReplyNotifier(
            $comments,
            $unsubscribes,
            $users,
            $access,
            $email ?? $this->createStub(TopicReplyEmail::class),
            new MockClock(),
            'test-secret',
        );
    }

    private function topic(): Topic
    {
        $topic = new Topic();
        new ReflectionProperty(Topic::class, 'id')->setValue($topic, 9);
        $topic->setTitle('Satzungsänderung');
        $topic->setAuthor($this->user(self::CREATOR));
        $topic->setCreatedAt(new DateTimeImmutable('2026-05-04 09:00'));

        return $topic;
    }

    private function user(int $id): User
    {
        $user = new User();
        new ReflectionProperty(User::class, 'id')->setValue($user, $id);
        $user->setName('member-' . $id);

        return $user;
    }
}
