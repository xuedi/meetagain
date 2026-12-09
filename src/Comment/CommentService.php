<?php declare(strict_types=1);

namespace App\Comment;

use App\Entity\Comment;
use App\Entity\User;
use App\Repository\CommentRepository;
use App\Service\Security\ContentSanitizer;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

final readonly class CommentService
{
    public function __construct(
        private CommentRepository $repository,
        private EntityManagerInterface $em,
        private ContentSanitizer $sanitizer,
        private TargetRegistry $registry,
    ) {}

    public function findComment(int $id): ?Comment
    {
        return $this->repository->find($id);
    }

    /**
     * @return array<Comment>
     */
    public function getFor(string $targetType, int $targetId): array
    {
        return $this->repository->findForTarget($targetType, $targetId);
    }

    /**
     * @return array<Comment>
     */
    public function getPageBefore(string $targetType, int $targetId, ?int $before, int $limit): array
    {
        return $this->repository->findForTargetBefore($targetType, $targetId, $before, $limit);
    }

    public function countFor(string $targetType, int $targetId): int
    {
        return $this->repository->countForTarget($targetType, $targetId);
    }

    public function create(string $targetType, int $targetId, User $user, string $content): Comment
    {
        $clean = $this->sanitizer->toPlainText($content);
        if ($clean === '') {
            throw new InvalidContentException(InvalidContentException::REASON_EMPTY);
        }
        if (mb_strlen($clean) > Comment::MAX_CONTENT_LENGTH) {
            throw new InvalidContentException(InvalidContentException::REASON_TOO_LONG);
        }

        $comment = new Comment();
        $comment->setTargetType($targetType);
        $comment->setTargetId($targetId);
        $comment->setUser($user);
        $comment->setContent($clean);
        $comment->setCreatedAt(new DateTimeImmutable());

        $this->em->persist($comment);
        $this->em->flush();

        $this->registry->providerFor($targetType)?->onCommentCreated($targetId, (int) $user->getId());

        return $comment;
    }

    public function isUnreadBy(string $targetType, int $targetId, int $userId): bool
    {
        $thread = $this->repository->findForTarget($targetType, $targetId);
        if ($thread === []) {
            return false;
        }

        $latest = $thread[0];
        if ($latest->getUser()?->getId() === $userId) {
            return false;
        }

        foreach ($thread as $comment) {
            if ($comment->getUser()?->getId() === $userId) {
                return $comment->getCreatedAt() < $latest->getCreatedAt();
            }
        }

        return true;
    }

    public function canDelete(Comment $comment, User $user): bool
    {
        if (in_array('ROLE_ADMIN', $user->getRoles(), true)) {
            return true;
        }

        return $comment->getUser()?->getId() === $user->getId();
    }

    public function sendableTarget(string $targetType): ?SendableTargetInterface
    {
        $provider = $this->registry->providerFor($targetType);

        return $provider instanceof SendableTargetInterface ? $provider : null;
    }

    public function canNotify(Comment $comment, User $user): bool
    {
        $target = $this->sendableTarget((string) $comment->getTargetType());
        $isOwn = $comment->getUser()?->getId() === $user->getId();
        if ($target === null || $comment->getNotifiedAt() !== null || !$isOwn) {
            return false;
        }

        $targetId = (int) $comment->getTargetId();
        if (!$target->canSend($targetId)) {
            return false;
        }

        return $target->countRecipients($targetId, (int) $user->getId()) > 0;
    }

    public function notify(Comment $comment, User $user): int
    {
        $target = $this->sendableTarget((string) $comment->getTargetType());
        if ($target === null || !$this->canNotify($comment, $user)) {
            return 0;
        }

        $comment->setNotifiedAt(new DateTimeImmutable());
        $this->em->flush();

        return $target->send((int) $comment->getTargetId(), (int) $user->getId(), (string) $comment->getContent());
    }

    public function delete(Comment $comment): void
    {
        $this->em->remove($comment);
        $this->em->flush();
    }

    public function deleteAllFor(string $targetType, int $targetId): void
    {
        $this->repository->deleteForTarget($targetType, $targetId);
    }
}
