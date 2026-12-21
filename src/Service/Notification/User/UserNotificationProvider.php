<?php declare(strict_types=1);

namespace App\Service\Notification\User;

use App\Entity\User;
use App\Repository\MessageRepository;
use App\Service\Member\ProfileService;
use Symfony\Contracts\Translation\TranslatorInterface;

readonly class UserNotificationProvider implements NotificationProviderInterface
{
    public function __construct(
        private MessageRepository $messageRepo,
        private ProfileService $profileService,
        private TranslatorInterface $translator,
    ) {}

    public function getNotifications(User $user): array
    {
        $items = [];

        if ($this->messageRepo->hasNewMessages($user)) {
            $unreadCount = $this->getUnreadMessageCount($user);

            $items[] = new NotificationItem(
                label: $this->translator->trans('chrome.notification_unread_messages', ['%count%' => $unreadCount]),
                icon: 'fa-envelope',
                route: 'app_profile_messages',
            );
        }

        if ($this->profileService->asksForLocation($user)) {
            $items[] = new NotificationItem(
                label: $this->translator->trans('chrome.notification_location_missing'),
                icon: 'fa-location-dot',
                route: 'app_profile_location',
                key: 'location_missing',
                level: Level::Info,
            );
        }

        return $items;
    }

    private function getUnreadMessageCount(User $user): int
    {
        return $this->messageRepo->count(['receiver' => $user, 'wasRead' => false]);
    }
}
