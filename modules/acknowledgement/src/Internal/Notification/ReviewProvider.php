<?php declare(strict_types=1);

namespace Module\Acknowledgement\Internal\Notification;

use App\Entity\User;
use App\Service\Notification\User\ReviewNotificationItem;
use App\Service\Notification\User\ReviewNotificationProviderInterface;
use Module\Acknowledgement\Internal\Answers;
use Module\Acknowledgement\Internal\Watchlist;
use Override;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class ReviewProvider implements ReviewNotificationProviderInterface
{
    public function __construct(
        private Answers $answers,
        private Watchlist $watchlist,
        private RouterInterface $router,
        private TranslatorInterface $translator,
    ) {}

    #[Override]
    public function getIdentifier(): string
    {
        return 'page_versions';
    }

    #[Override]
    public function getReviewItems(User $user): array
    {
        $items = [];
        foreach ($this->answers->waitingVersions($user) as $version) {
            $items[] = new ReviewNotificationItem(
                id: (string) $version->getId(),
                description: $this->translator->trans('review_page_version.request', ['%page%' => $this->watchlist->versionTitle(
                    $version,
                    $user->getLocale(),
                )]),
                canDeny: false,
                icon: 'file-signature',
                detailUrl: $this->router->generate('app_review_page_version', ['id' => $version->getId()]),
                canApprove: false,
            );
        }

        return $items;
    }

    #[Override]
    public function approveItem(User $user, string $itemId): void
    {
        throw new AccessDeniedException();
    }

    #[Override]
    public function denyItem(User $user, string $itemId): void
    {
        throw new AccessDeniedException();
    }
}
