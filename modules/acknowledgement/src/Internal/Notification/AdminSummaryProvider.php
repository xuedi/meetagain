<?php declare(strict_types=1);

namespace Module\Acknowledgement\Internal\Notification;

use App\Entity\User;
use App\Service\Notification\Admin\AdminNotificationItem;
use App\Service\Notification\Admin\AdminNotificationProviderInterface;
use DateTimeImmutable;
use Module\Acknowledgement\Internal\State;
use Module\Acknowledgement\Internal\Watchlist;
use Override;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

final readonly class AdminSummaryProvider implements AdminNotificationProviderInterface
{
    public function __construct(
        private Warnings $warnings,
        private Watchlist $watchlist,
        private Security $security,
    ) {}

    #[Override]
    public function getSection(): TranslatableInterface
    {
        return new TranslatableMessage('admin_page_version.summary_section');
    }

    #[Override]
    public function getPendingItems(User $recipient): array
    {
        if (!$this->security->isGrantedForUser($recipient, 'ROLE_ADMIN')) {
            return [];
        }

        $items = [];
        foreach ($this->warnings->all() as ['page' => $page, 'state' => $state]) {
            $items[] = new AdminNotificationItem(
                label: new TranslatableMessage($this->warnings->messageKey($state), [
                    '%page%' => $this->watchlist->title($page, $recipient->getLocale()),
                ]),
                route: 'app_admin_page_version_show',
                routeParams: ['id' => $page->getId()],
            );
        }

        return $items;
    }

    #[Override]
    public function getLatestPendingAt(): ?DateTimeImmutable
    {
        $latest = null;
        foreach ($this->warnings->all() as ['page' => $page, 'state' => $state]) {
            $edited = $page->getEditedAt() ?? $page->getAddedAt();
            $since = $state === State::Changed ? $edited : $page->getAddedAt();
            $latest = $latest === null ? $since : max($latest, $since);
        }

        return $latest;
    }
}
