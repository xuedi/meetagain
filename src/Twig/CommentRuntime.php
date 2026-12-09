<?php declare(strict_types=1);

namespace App\Twig;

use App\Comment\CommentService;
use App\Comment\TargetRegistry;
use App\Entity\Comment;
use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Environment;
use Twig\Extension\RuntimeExtensionInterface;

final readonly class CommentRuntime implements RuntimeExtensionInterface
{
    public const string SECTION_TEMPLATE = '_components/comment/section.html.twig';

    public function __construct(
        private CommentService $commentService,
        private TargetRegistry $registry,
        private Environment $twig,
        private Security $security,
    ) {}

    public function section(string $targetType, int $targetId, bool $showHeading = true): string
    {
        $provider = $this->registry->providerFor($targetType);
        if ($provider === null) {
            return '';
        }

        $sendable = $this->commentService->sendableTarget($targetType);
        $user = $this->security->getUser();
        $sendRecipients = 0;
        if ($sendable !== null && $user instanceof User && $sendable->canSend($targetId)) {
            $sendRecipients = $sendable->countRecipients($targetId, (int) $user->getId());
        }

        return $this->twig->render(self::SECTION_TEMPLATE, [
            'targetType' => $targetType,
            'targetId' => $targetId,
            'comments' => $this->commentService->getFor($targetType, $targetId),
            'canComment' => $provider->canComment($targetId),
            'maxLength' => Comment::MAX_CONTENT_LENGTH,
            'showHeading' => $showHeading,
            'sendWording' => $sendable?->sendWording($sendRecipients),
            'canSend' => $sendRecipients > 0,
        ]);
    }
}
