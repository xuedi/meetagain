<?php declare(strict_types=1);

namespace App\Portability\Section;

use App\Comment\EventTargetProvider;
use App\Entity\Comment;
use App\Entity\Event;
use App\Entity\Topic;
use App\Entity\User;
use App\Portability\DataCategory;
use App\Portability\ImageWriterInterface;
use App\Portability\ImportContext;
use App\Portability\Outcome;
use App\Portability\PurgeContext;
use App\Portability\Scope;
use App\Portability\SectionInterface;
use App\Service\TownHall\TopicService;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;
use Module\Circulation\Contract\CirculationInterface;
use Override;

readonly class CommentsSection implements SectionInterface
{
    private const array ENTITY_TARGETS = [EventTargetProvider::TYPE, TopicService::TYPE, CirculationInterface::COMMENT_TARGET];

    public function __construct(
        private EntityManagerInterface $em,
        private TopicsSection $topics,
        private CirculationSection $circulation,
    ) {}

    #[Override]
    public function getKey(): string
    {
        return 'comments';
    }

    #[Override]
    public function getOrder(): int
    {
        return 80;
    }

    #[Override]
    public function export(Scope $scope, ImageWriterInterface $images): array
    {
        $rows = [];
        foreach ($this->exportedComments($scope) as $comment) {
            $rows[] = [
                ...$this->identity($comment),
                'content' => $comment->getContent(),
                'notified_at' => $comment->getNotifiedAt()?->format(DateTimeInterface::ATOM),
            ];
        }

        return $rows;
    }

    /**
     * @return list<Comment>
     */
    public function exportedComments(Scope $scope): array
    {
        $targets = [
            ...$scope->itemIds,
            EventTargetProvider::TYPE => $scope->eventIds,
            TopicService::TYPE => $this->topics->exportedIds($scope),
            CirculationInterface::COMMENT_TARGET => $this->circulation->exportedHandoverIds($scope),
        ];
        ksort($targets);

        $exported = [];
        foreach ($targets as $targetType => $targetIds) {
            if ($targetIds === []) {
                continue;
            }

            $comments = $this->em->getRepository(Comment::class)->findBy(['targetType' => $targetType, 'targetId' => $targetIds], ['id' => 'ASC']);
            foreach ($comments as $comment) {
                $author = $comment->getUser();
                if ($author !== null && !$scope->grants($author, DataCategory::Interactions)) {
                    continue;
                }
                $exported[] = $comment;
            }
        }

        return $exported;
    }

    /**
     * @return array{target_type: string, target_ref: int|null, email: string|null, created_at: string|null}
     */
    public function identity(Comment $comment): array
    {
        return [
            'target_type' => (string) $comment->getTargetType(),
            'target_ref' => $comment->getTargetId(),
            'email' => $comment->getUser()?->getEmail(),
            'created_at' => $comment->getCreatedAt()?->format(DateTimeInterface::ATOM),
        ];
    }

    /**
     * @param array<array-key, mixed> $identity
     */
    public function findImported(array $identity, ImportContext $context): ?Comment
    {
        $targetType = (string) ($identity['target_type'] ?? '');
        $targetId = $this->targetId($targetType, $identity['target_ref'] ?? null, $context);
        $createdAt = $this->date($identity['created_at'] ?? null);
        $email = $identity['email'] ?? null;
        $author = $context->resolveRef(User::class, $email);
        $authorMissing = $email !== null && $author === null;
        if ($targetId === null || $createdAt === null || $authorMissing) {
            return null;
        }

        return $this->em
            ->getRepository(Comment::class)
            ->findOneBy(['targetType' => $targetType, 'targetId' => $targetId, 'user' => $author, 'createdAt' => $createdAt]);
    }

    #[Override]
    public function import(array $rows, ImportContext $context): void
    {
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $targetType = (string) ($row['target_type'] ?? '');
            $isItemTarget = !in_array($targetType, self::ENTITY_TARGETS, true);
            if ($isItemTarget && !$context->knowsItemType($targetType)) {
                $context->count($this->getKey(), Outcome::Skipped);
                continue;
            }

            $targetId = $this->targetId($targetType, $row['target_ref'] ?? null, $context);
            $email = $row['email'] ?? null;
            $author = $context->resolveRef(User::class, $email);

            $authorMissing = $email !== null && $author === null;
            if ($targetId === null || $authorMissing) {
                $context->count($this->getKey(), Outcome::Dropped);
                continue;
            }

            $createdAt = $this->date($row['created_at'] ?? null);
            if ($createdAt !== null && $this->exists($targetType, $targetId, $author, $createdAt)) {
                $context->count($this->getKey(), Outcome::Matched);
                continue;
            }

            if ($context->namesMatchedUser($email)) {
                $context->count($this->getKey(), Outcome::Withheld);
                continue;
            }

            $comment = new Comment();
            $comment->setTargetType($targetType);
            $comment->setTargetId($targetId);
            $comment->setUser($author);
            $comment->setCreatedAt($createdAt ?? new DateTimeImmutable());
            $comment->setContent((string) ($row['content'] ?? ''));
            $comment->setNotifiedAt($this->date($row['notified_at'] ?? null));

            $this->em->persist($comment);
            $context->count($this->getKey(), Outcome::Created);
        }
    }

    private function exists(string $targetType, int $targetId, ?User $author, DateTimeImmutable $createdAt): bool
    {
        return $this->em
            ->getRepository(Comment::class)
            ->findOneBy([
                'targetType' => $targetType,
                'targetId' => $targetId,
                'user' => $author,
                'createdAt' => $createdAt,
            ]) instanceof Comment;
    }

    private function targetId(string $targetType, mixed $ref, ImportContext $context): ?int
    {
        return match ($targetType) {
            EventTargetProvider::TYPE => $context->resolveRef(Event::class, $ref)?->getId(),
            TopicService::TYPE => $context->resolveRef(Topic::class, $ref)?->getId(),
            CirculationInterface::COMMENT_TARGET => $context->resolveId(CirculationInterface::COMMENT_TARGET, $ref),
            default => $context->resolveItem($targetType, $ref),
        };
    }

    private function date(mixed $value): ?DateTimeImmutable
    {
        return is_string($value) && $value !== '' ? new DateTimeImmutable($value) : null;
    }

    #[Override]
    public function purge(PurgeContext $context): void
    {
        $this->em->createQuery('DELETE App\Entity\Comment e')->execute();
    }
}
