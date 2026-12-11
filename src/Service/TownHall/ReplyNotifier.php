<?php declare(strict_types=1);

namespace App\Service\TownHall;

use App\Emails\Types\TopicReplyEmail;
use App\Entity\Topic;
use App\Entity\User;
use App\Repository\CommentRepository;
use App\Repository\TopicUnsubscribeRepository;
use App\Repository\UserRepository;
use DateTimeImmutable;
use Psr\Clock\ClockInterface;
use SensitiveParameter;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

readonly class ReplyNotifier
{
    public function __construct(
        private CommentRepository $comments,
        private TopicUnsubscribeRepository $unsubscribes,
        private UserRepository $users,
        private AccessService $accessService,
        private TopicReplyEmail $email,
        private ClockInterface $clock,
        #[SensitiveParameter]
        #[Autowire('%kernel.secret%')]
        private string $secret,
    ) {}

    public function notify(Topic $topic, User $replier): int
    {
        $topicId = (int) $topic->getId();
        $sent = 0;
        foreach ($this->recipientIds($topic, (int) $replier->getId()) as $userId) {
            $recipient = $this->users->find($userId);
            if (!$recipient instanceof User || !$this->accessService->canAccess($recipient)) {
                continue;
            }

            $context = [
                'user' => $recipient,
                'topic' => $topic,
                'authorName' => (string) $replier->getName(),
                'unsubscribePath' => sprintf('townhall/forum/%d/unsubscribe/%d/%s', $topicId, $userId, $this->token($userId, $topicId)),
            ];
            if (!$this->email->guardCheck($context)) {
                continue;
            }

            $sent += $this->email->send($context);
        }

        return $sent;
    }

    /**
     * @return list<int> participants for whom this reply is the first one since their own last word
     */
    public function recipientIds(Topic $topic, int $replierId): array
    {
        $topicId = (int) $topic->getId();
        $timeline = $this->comments->findAuthorTimeline(TopicService::TYPE, $topicId);

        $lastWord = [];
        $authorId = $topic->getAuthor()?->getId();
        if ($authorId !== null) {
            $lastWord[$authorId] = $topic->getCreatedAt() ?? new DateTimeImmutable('@0');
        }
        foreach ($timeline as $entry) {
            $lastWord[$entry['userId']] = $entry['createdAt'];
        }

        unset($lastWord[$replierId]);
        foreach ($this->unsubscribes->findUserIdsForTopic($topicId) as $unsubscribedId) {
            unset($lastWord[$unsubscribedId]);
        }

        $recipients = [];
        foreach ($lastWord as $userId => $since) {
            if ($this->repliesSince($timeline, $userId, $since) === 1) {
                $recipients[] = $userId;
            }
        }

        return $recipients;
    }

    public function isParticipant(Topic $topic, User $user): bool
    {
        if ($topic->getAuthor()?->getId() === $user->getId()) {
            return true;
        }

        foreach ($this->comments->findAuthorTimeline(TopicService::TYPE, (int) $topic->getId()) as $entry) {
            if ($entry['userId'] === $user->getId()) {
                return true;
            }
        }

        return false;
    }

    public function isUnsubscribed(Topic $topic, User $user): bool
    {
        return $this->unsubscribes->isUnsubscribed((int) $user->getId(), (int) $topic->getId());
    }

    public function unsubscribe(int $topicId, int $userId): void
    {
        $this->unsubscribes->unsubscribe($userId, $topicId, $this->clock->now());
    }

    public function resubscribe(int $topicId, int $userId): void
    {
        $this->unsubscribes->resubscribe($userId, $topicId);
    }

    public function isValidToken(int $userId, int $topicId, #[SensitiveParameter] string $token): bool
    {
        return hash_equals($this->token($userId, $topicId), $token);
    }

    private function token(int $userId, int $topicId): string
    {
        return hash_hmac('sha256', sprintf('topic-unsubscribe|%d|%d', $userId, $topicId), $this->secret);
    }

    /**
     * @param list<array{userId: int, createdAt: DateTimeImmutable}> $timeline
     */
    private function repliesSince(array $timeline, int $userId, DateTimeImmutable $since): int
    {
        $count = 0;
        foreach ($timeline as $entry) {
            if ($entry['userId'] !== $userId && $entry['createdAt']->getTimestamp() >= $since->getTimestamp()) {
                $count++;
            }
        }

        return $count;
    }
}
