<?php declare(strict_types=1);

namespace App\Filter\Event;

use App\Entity\Event;
use App\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Decides whether a viewer sees the details of an event: its description, venue, attached items and
 * who said yes. Any implementation answering false hides them; with none registered every event shows
 * its details. A null viewer is a guest.
 */
#[AutoconfigureTag]
interface EventDetailVisibilityFilterInterface
{
    public function isDetailVisible(Event $event, ?User $viewer): bool;
}
