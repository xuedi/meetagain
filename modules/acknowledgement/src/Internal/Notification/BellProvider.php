<?php declare(strict_types=1);

namespace Module\Acknowledgement\Internal\Notification;

use App\Entity\User;
use App\Service\Notification\User\Level;
use App\Service\Notification\User\NotificationItem;
use App\Service\Notification\User\NotificationProviderInterface;
use Module\Acknowledgement\Internal\State;
use Module\Acknowledgement\Internal\Watchlist;
use Override;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class BellProvider implements NotificationProviderInterface
{
    public function __construct(
        private Warnings $warnings,
        private Watchlist $watchlist,
        private Security $security,
        private TranslatorInterface $translator,
    ) {}

    #[Override]
    public function getNotifications(User $user): array
    {
        if (!$this->security->isGrantedForUser($user, 'ROLE_ADMIN')) {
            return [];
        }

        $items = [];
        foreach ($this->warnings->all() as ['page' => $page, 'state' => $state]) {
            $title = $this->watchlist->title($page, $this->translator->getLocale());
            $items[] = new NotificationItem(label: $this->translator->trans($this->warnings->messageKey($state), [
                '%page%' => $title,
            ]), icon: 'fa-file-signature', route: 'app_admin_page_version_show', routeParams: ['id' => $page->getId()], key: 'page_version_' . $state->value, level: $state === State::Changed ? Level::Action : Level::Warning);
        }

        return $items;
    }
}
