<?php declare(strict_types=1);

namespace App\Service\Notification\User;

use App\Entity\User;
use App\Service\Member\Restrictions;
use App\Service\Support\RestrictionConversation;
use Override;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class RestrictionNotificationProvider implements NotificationProviderInterface
{
    public function __construct(
        private Restrictions $restrictions,
        private RestrictionConversation $conversation,
        private TranslatorInterface $translator,
    ) {}

    #[Override]
    public function getNotifications(User $user): array
    {
        $restrictions = $this->restrictions->of($user);
        if ($restrictions === []) {
            return [];
        }

        $label = 'restriction.notification';
        foreach ($restrictions as $restriction) {
            if ($this->conversation->isAnswered($user, $restriction)) {
                $label = 'restriction.notification_answered';
            }
        }

        return [
            new NotificationItem(label: $this->translator->trans($label), icon: 'fa-lock', route: 'app_profile_config_restricted'),
        ];
    }
}
