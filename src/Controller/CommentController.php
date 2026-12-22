<?php declare(strict_types=1);

namespace App\Controller;

use App\Comment\AttachableTargetInterface;
use App\Comment\AttachmentService;
use App\Comment\CommentService;
use App\Comment\InvalidContentException;
use App\Comment\TargetProviderInterface;
use App\Comment\TargetRegistry;
use App\Entity\Comment;
use App\Security\OpenWhileRestricted;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/comment')]
final class CommentController extends AbstractController
{
    public function __construct(
        private readonly CommentService $commentService,
        private readonly TargetRegistry $registry,
        private readonly TranslatorInterface $translator,
        private readonly AttachmentService $attachments,
    ) {}

    #[Route('/{targetType}/{targetId}', name: 'app_comment_create', requirements: ['targetType' => '[a-z_]+', 'targetId' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function create(Request $request, string $targetType, int $targetId): Response
    {
        $this->guardCsrf($request, 'app_comment_create' . $targetType . $targetId);
        $provider = $this->resolveProvider($targetType);
        $returnUrl = $provider->getReturnUrl($targetId);
        if ($returnUrl === null) {
            throw $this->createNotFoundException();
        }

        if (!$provider->canComment($targetId)) {
            $this->addFlash('warning', 'comment.flash_not_allowed');

            return $this->redirect($returnUrl);
        }

        $user = $this->getAuthedUser();
        try {
            $comment = $this->commentService->create(
                $targetType,
                $targetId,
                $user,
                (string) $request->request->get('content', ''),
                $this->uploadedFiles($request),
            );
        } catch (InvalidContentException $exception) {
            $this->flashInvalid($exception);

            return $this->redirect($returnUrl);
        }

        $this->addFlash('action', 'comment-form-success');
        if ($request->request->has('notify')) {
            $this->flashSent($this->commentService->notify($comment, $user));

            return $this->redirect($returnUrl);
        }

        $this->addFlash('success', 'comment.flash_created');

        return $this->redirect($returnUrl);
    }

    #[Route(
        '/{targetType}/{targetId}/notify/{id}',
        name: 'app_comment_notify',
        requirements: ['targetType' => '[a-z_]+', 'targetId' => '\d+', 'id' => '\d+'],
        methods: ['POST'],
    )]
    #[IsGranted('ROLE_USER')]
    public function notify(Request $request, string $targetType, int $targetId, int $id): Response
    {
        $this->guardCsrf($request, 'app_comment_notify' . $id);
        $provider = $this->resolveProvider($targetType);
        $returnUrl = $provider->getReturnUrl($targetId);
        if ($returnUrl === null) {
            throw $this->createNotFoundException();
        }

        $comment = $this->commentService->findComment($id);
        if ($comment === null || $comment->getTargetType() !== $targetType || $comment->getTargetId() !== $targetId) {
            throw $this->createNotFoundException();
        }

        $this->flashSent($this->commentService->notify($comment, $this->getAuthedUser()));

        return $this->redirect($returnUrl);
    }

    #[Route(
        '/{targetType}/{targetId}/delete/{id}',
        name: 'app_comment_delete',
        requirements: ['targetType' => '[a-z_]+', 'targetId' => '\d+', 'id' => '\d+'],
        methods: ['POST'],
    )]
    #[OpenWhileRestricted]
    #[IsGranted('ROLE_USER')]
    public function delete(Request $request, string $targetType, int $targetId, int $id): Response
    {
        $this->guardCsrf($request, 'app_comment_delete' . $id);
        $provider = $this->resolveProvider($targetType);
        $returnUrl = $provider->getReturnUrl($targetId);
        if ($returnUrl === null) {
            throw $this->createNotFoundException();
        }

        $comment = $this->commentService->findComment($id);
        if ($comment === null || $comment->getTargetType() !== $targetType || $comment->getTargetId() !== $targetId) {
            throw $this->createNotFoundException();
        }

        if (!$this->commentService->canDelete($comment, $this->getAuthedUser())) {
            $this->addFlash('warning', 'comment.flash_not_allowed');

            return $this->redirect($returnUrl);
        }

        $this->commentService->delete($comment);
        $this->addFlash('success', 'comment.flash_deleted');

        return $this->redirect($returnUrl);
    }

    #[Route(
        '/{targetType}/{targetId}/edit/{id}',
        name: 'app_comment_edit',
        requirements: ['targetType' => '[a-z_]+', 'targetId' => '\d+', 'id' => '\d+'],
        methods: ['POST'],
    )]
    #[IsGranted('ROLE_USER')]
    public function edit(Request $request, string $targetType, int $targetId, int $id): Response
    {
        $this->guardCsrf($request, 'app_comment_edit' . $id);
        $provider = $this->resolveProvider($targetType);
        $returnUrl = $provider->getReturnUrl($targetId);
        if ($returnUrl === null) {
            throw $this->createNotFoundException();
        }

        $comment = $this->commentService->findComment($id);
        if ($comment === null || $comment->getTargetType() !== $targetType || $comment->getTargetId() !== $targetId) {
            throw $this->createNotFoundException();
        }

        if (!$provider->canComment($targetId) || !$this->commentService->canEdit($comment, $this->getAuthedUser())) {
            $this->addFlash('warning', 'comment.flash_not_allowed');

            return $this->redirect($returnUrl);
        }

        $removeIds = array_values(array_map(intval(...), $request->request->all('remove_attachments')));
        try {
            $this->commentService->edit($comment, (string) $request->request->get('content', ''), $this->uploadedFiles($request), $removeIds);
        } catch (InvalidContentException $exception) {
            $this->flashInvalid($exception);

            return $this->redirect($returnUrl);
        }

        $this->addFlash('success', 'comment.flash_edited');
        $this->addFlash('action', 'comment-edit-success');

        return $this->redirect($returnUrl);
    }

    #[Route(
        '/attachment/{id}/{variant}',
        name: 'app_comment_attachment',
        requirements: ['id' => '\d+', 'variant' => 'original|thumbnail|display'],
        defaults: ['variant' => AttachmentService::VARIANT_ORIGINAL],
        methods: ['GET'],
    )]
    public function attachment(int $id, string $variant): Response
    {
        $attachment = $this->attachments->find($id);
        $comment = $attachment?->getComment();
        if ($attachment === null || !$comment instanceof Comment || !$this->mayRead($comment)) {
            throw $this->createNotFoundException();
        }

        $stream = $this->attachments->open($attachment, $variant);
        if ($stream === null) {
            throw $this->createNotFoundException();
        }

        $isOriginal = $variant === AttachmentService::VARIANT_ORIGINAL;
        $isInline = !$isOriginal || $this->attachments->isInline($attachment);
        $asciiName = (string) preg_replace('/[^\x20-\x7E]|[%\/\\\\]/', '_', $attachment->getOriginalName());
        $disposition = HeaderUtils::makeDisposition(
            $isInline ? HeaderUtils::DISPOSITION_INLINE : HeaderUtils::DISPOSITION_ATTACHMENT,
            $attachment->getOriginalName(),
            $asciiName,
        );

        $response = new StreamedResponse(static function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        });
        $response->headers->set('Content-Type', $isOriginal ? $attachment->getMimeType() : AttachmentService::RENDITION_MIME_TYPE);
        $stat = fstat($stream);
        if ($stat !== false) {
            $response->headers->set('Content-Length', (string) $stat['size']);
        }
        $response->headers->set('Content-Disposition', $disposition);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Cache-Control', 'private, no-store');
        if ($isInline) {
            $response->headers->set('Content-Security-Policy', 'sandbox');
        }

        return $response;
    }

    private function mayRead(Comment $comment): bool
    {
        $targetId = (int) $comment->getTargetId();
        $provider = $this->registry->providerFor((string) $comment->getTargetType());
        if (!$provider instanceof AttachableTargetInterface || $provider->getReturnUrl($targetId) === null) {
            return false;
        }

        return $provider->canRead($targetId);
    }

    /**
     * @return list<UploadedFile>
     */
    private function uploadedFiles(Request $request): array
    {
        $files = [];
        foreach ($request->files->all('files') as $file) {
            if ($file instanceof UploadedFile) {
                $files[] = $file;
            }
        }

        return $files;
    }

    private function flashInvalid(InvalidContentException $exception): void
    {
        $message = match ($exception->reason) {
            InvalidContentException::REASON_TOO_LONG => 'comment.flash_too_long',
            InvalidContentException::REASON_FILE_TYPE => 'comment.flash_file_type',
            InvalidContentException::REASON_FILE_SIZE => $this->translator->trans('comment.flash_file_size', [
                '%size%' => (AttachmentService::MAX_FILE_BYTES / 1024) / 1024,
            ]),
            InvalidContentException::REASON_FILE_COUNT => $this->translator->trans('comment.flash_file_count', ['%count%' => AttachmentService::MAX_FILES]),
            InvalidContentException::REASON_UPLOAD_BUDGET => 'comment.flash_upload_budget',
            default => 'comment.flash_empty',
        };

        $this->addFlash('error', $message);
    }

    private function flashSent(int $sent): void
    {
        if ($sent === 0) {
            $this->addFlash('warning', 'comment.flash_not_sent');

            return;
        }

        $this->addFlash('success', $this->translator->trans('comment.flash_sent', ['%count%' => $sent]));
        $this->addFlash('action', 'comment-send-success');
    }

    private function resolveProvider(string $targetType): TargetProviderInterface
    {
        $provider = $this->registry->providerFor($targetType);
        if ($provider === null) {
            throw $this->createNotFoundException();
        }

        return $provider;
    }

    private function guardCsrf(Request $request, string $tokenId): void
    {
        if (!$this->isCsrfTokenValid($tokenId, (string) $request->request->get('_token'))) {
            throw new BadRequestHttpException('Invalid CSRF token.');
        }
    }
}
