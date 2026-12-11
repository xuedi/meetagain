<?php declare(strict_types=1);

namespace App\Comment;

use App\Entity\Comment;
use App\Entity\User;
use App\Repository\CommentRepository;
use App\Service\Security\ContentSanitizer;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final readonly class CommentService
{
    public function __construct(
        private CommentRepository $repository,
        private EntityManagerInterface $em,
        private ContentSanitizer $sanitizer,
        private TargetRegistry $registry,
        private AttachmentService $attachments,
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

    /**
     * @param list<UploadedFile> $files
     * @throws InvalidContentException
     */
    public function create(string $targetType, int $targetId, User $user, string $content, array $files = []): Comment
    {
        $this->guardFiles($targetType, $files, $user, 0);
        $clean = $this->cleanContent($targetType, $content, count($files));

        $comment = new Comment();
        $comment->setTargetType($targetType);
        $comment->setTargetId($targetId);
        $comment->setUser($user);
        $comment->setContent($clean);
        $comment->setCreatedAt(new DateTimeImmutable());

        $this->attachments->attach($comment, $user, $files);
        $this->em->persist($comment);
        $this->em->flush();

        $this->registry->providerFor($targetType)?->onCommentCreated($targetId, (int) $user->getId());

        return $comment;
    }

    public function canEdit(Comment $comment, User $user): bool
    {
        return $comment->getUser()?->getId() === $user->getId();
    }

    /**
     * @param list<UploadedFile> $files
     * @param list<int> $removeAttachmentIds
     * @throws InvalidContentException
     */
    public function edit(Comment $comment, string $content, array $files = [], array $removeAttachmentIds = []): void
    {
        $targetType = (string) $comment->getTargetType();
        $removed = [];
        foreach ($comment->getAttachments() as $attachment) {
            if (in_array($attachment->getId(), $removeAttachmentIds, true)) {
                $removed[] = $attachment;
            }
        }

        $remaining = $comment->getAttachments()->count() - count($removed);
        $this->guardFiles($targetType, $files, $comment->getUser(), $remaining);
        $clean = $this->cleanContent($targetType, $content, $remaining + count($files));

        $this->attachments->attach($comment, $comment->getUser(), $files, $this->nextPosition($comment));
        foreach ($removed as $attachment) {
            $comment->removeAttachment($attachment);
            $this->em->remove($attachment);
        }

        $comment->setContent($clean);
        $comment->setEditedAt(new DateTimeImmutable());
        $this->em->flush();

        foreach ($removed as $attachment) {
            $this->attachments->removeFiles($attachment);
        }
    }

    public function attachableTarget(string $targetType): ?AttachableTargetInterface
    {
        $provider = $this->registry->providerFor($targetType);

        return $provider instanceof AttachableTargetInterface ? $provider : null;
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
        $attachments = $comment->getAttachments()->toArray();
        $this->em->remove($comment);
        $this->em->flush();

        foreach ($attachments as $attachment) {
            $this->attachments->removeFiles($attachment);
        }
    }

    public function deleteAllFor(string $targetType, int $targetId): void
    {
        $this->attachments->removeFilesForTarget($targetType, $targetId);
        $this->repository->deleteForTarget($targetType, $targetId);
    }

    /**
     * @param list<UploadedFile> $files
     * @throws InvalidContentException
     */
    private function guardFiles(string $targetType, array $files, ?User $uploader, int $alreadyAttached): void
    {
        if ($files === []) {
            return;
        }
        if ($this->attachableTarget($targetType) === null) {
            throw new InvalidContentException(InvalidContentException::REASON_FILE_COUNT);
        }

        $this->attachments->validate($files, $uploader, $alreadyAttached);
    }

    /**
     * @throws InvalidContentException
     */
    private function cleanContent(string $targetType, string $content, int $fileCount): string
    {
        $clean = $this->sanitizer->toPlainText($content);
        $textOptional = $fileCount > 0 && $this->attachableTarget($targetType)?->isTextOptional() === true;
        if ($clean === '' && !$textOptional) {
            throw new InvalidContentException(InvalidContentException::REASON_EMPTY);
        }
        if (mb_strlen($clean) > Comment::MAX_CONTENT_LENGTH) {
            throw new InvalidContentException(InvalidContentException::REASON_TOO_LONG);
        }

        return $clean;
    }

    private function nextPosition(Comment $comment): int
    {
        $next = 0;
        foreach ($comment->getAttachments() as $attachment) {
            $next = max($next, $attachment->getPosition() + 1);
        }

        return $next;
    }
}
