<?php declare(strict_types=1);

namespace App\Portability\Section;

use App\Comment\AttachmentService;
use App\Comment\InvalidContentException;
use App\Entity\Comment;
use App\Entity\CommentAttachment;
use App\Entity\User;
use App\Portability\ImageWriterInterface;
use App\Portability\ImportContext;
use App\Portability\Outcome;
use App\Portability\PurgeContext;
use App\Portability\Scope;
use App\Portability\SectionInterface;
use App\Repository\CommentAttachmentRepository;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use RuntimeException;
use Symfony\Component\Mime\MimeTypes;

readonly class CommentAttachmentsSection implements SectionInterface
{
    public function __construct(
        private EntityManagerInterface $em,
        private CommentsSection $comments,
        private AttachmentService $attachments,
        private CommentAttachmentRepository $repository,
    ) {}

    #[Override]
    public function getKey(): string
    {
        return 'comment_attachments';
    }

    #[Override]
    public function getOrder(): int
    {
        return 82;
    }

    #[Override]
    public function export(Scope $scope, ImageWriterInterface $images): array
    {
        $rows = [];
        foreach ($this->comments->exportedComments($scope) as $comment) {
            foreach ($comment->getAttachments() as $attachment) {
                $uploader = $attachment->getUploader();
                if ($attachment->isRemoved() || !$scope->carriesUpload($uploader?->getId())) {
                    continue;
                }

                $contents = $this->attachments->read($attachment);
                if ($contents === null) {
                    continue;
                }

                $extension = MimeTypes::getDefault()->getExtensions($attachment->getMimeType())[0] ?? 'bin';
                $rows[] = [
                    'comment' => $this->comments->identity($comment),
                    'position' => $attachment->getPosition(),
                    'name' => $attachment->getOriginalName(),
                    'email' => $uploader?->getEmail(),
                    'created_at' => $attachment->getCreatedAt()?->format(DateTimeInterface::ATOM),
                    'path' => $images->addFile(sprintf('comment_attachment_%s.%s', sha1($contents), $extension), $contents),
                ];
            }
        }

        return $rows;
    }

    #[Override]
    public function import(array $rows, ImportContext $context): void
    {
        foreach ($rows as $row) {
            if (!is_array($row) || !is_array($row['comment'] ?? null)) {
                $context->count($this->getKey(), Outcome::Skipped);
                continue;
            }

            $comment = $this->comments->findImported($row['comment'], $context);
            $contents = $context->archivedFile($row['path'] ?? null, AttachmentService::MAX_FILE_BYTES);
            if ($comment === null || $contents === null) {
                $context->count($this->getKey(), Outcome::Dropped);
                continue;
            }

            $position = (int) ($row['position'] ?? 0);
            if ($this->repository->count(['comment' => $comment, 'position' => $position]) > 0) {
                $context->count($this->getKey(), Outcome::Matched);
                continue;
            }

            if ($context->isDryRun()) {
                $context->count($this->getKey(), Outcome::Created);
                continue;
            }

            $uploader = $context->resolveRef(User::class, $row['email'] ?? null);
            $attachment = $this->storeFromArchive($comment, $uploader, (string) ($row['name'] ?? 'file'), $contents);
            if ($attachment === null) {
                $context->count($this->getKey(), Outcome::Dropped);
                continue;
            }

            $attachment->setPosition($position);
            $createdAt = $row['created_at'] ?? null;
            if (is_string($createdAt) && $createdAt !== '') {
                $attachment->setCreatedAt(new DateTimeImmutable($createdAt));
            }
            $comment->addAttachment($attachment);
            $this->em->persist($attachment);
            $context->count($this->getKey(), Outcome::Created);
        }
    }

    #[Override]
    public function purge(PurgeContext $context): void
    {
        $this->em->createQuery('DELETE App\Entity\CommentAttachment e')->execute();
    }

    private function storeFromArchive(Comment $comment, ?User $uploader, string $name, string $contents): ?CommentAttachment
    {
        $path = tempnam(sys_get_temp_dir(), 'attachment');
        if ($path === false) {
            throw new RuntimeException('A temporary file could not be created.');
        }

        try {
            file_put_contents($path, $contents);

            return $this->attachments->store($comment, $uploader, $name, $path);
        } catch (InvalidContentException) {
            return null;
        } finally {
            unlink($path);
        }
    }
}
