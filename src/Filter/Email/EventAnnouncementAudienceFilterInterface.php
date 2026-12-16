<?php declare(strict_types=1);

namespace App\Filter\Email;

use App\Entity\Event;
use App\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Narrows the recipients of the one-time announcement of an event. Implementations may only remove
 * recipients, never add them, and the list passes through untouched when none is registered.
 */
#[AutoconfigureTag]
interface EventAnnouncementAudienceFilterInterface
{
    /**
     * @param list<User> $recipients
     * @return list<User>
     */
    public function filterEventAnnouncementAudience(Event $event, array $recipients): array;
}
