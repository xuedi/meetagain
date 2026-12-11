<?php declare(strict_types=1);

namespace Plugin\Books\Comment;

use App\Comment\TargetProviderInterface;
use Override;
use Plugin\Books\Service\BookService;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class BookTargetProvider implements TargetProviderInterface
{
    public function __construct(
        private BookService $bookService,
        private AuthorizationCheckerInterface $authorizationChecker,
        private UrlGeneratorInterface $urlGenerator,
    ) {}

    #[Override]
    public function getTypeKey(): string
    {
        return BookService::ITEM_TYPE;
    }

    #[Override]
    public function getReturnUrl(int $targetId): ?string
    {
        if ($this->bookService->get($targetId) === null) {
            return null;
        }

        return $this->urlGenerator->generate('app_plugin_books_book_show', ['id' => $targetId]);
    }

    #[Override]
    public function canComment(int $targetId): bool
    {
        return $this->authorizationChecker->isGranted('ROLE_USER') && $this->bookService->get($targetId) !== null;
    }

    #[Override]
    public function onCommentCreated(int $targetId, int $userId): void {}
}
