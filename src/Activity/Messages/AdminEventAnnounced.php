<?php declare(strict_types=1);

namespace App\Activity\Messages;

use App\Activity\MessageAbstract;

class AdminEventAnnounced extends MessageAbstract
{
    public const string TYPE = 'core.admin_event_announced';

    public function getType(): string
    {
        return self::TYPE;
    }

    public function validate(): MessageAbstract
    {
        $this->ensureHasKey('event_id');
        $this->ensureIsNumeric('event_id');
        $this->ensureHasKey('recipients');
        $this->ensureIsNumeric('recipients');

        return $this;
    }

    protected function renderText(): string
    {
        $eventId = $this->meta['event_id'];
        $recipients = (int) $this->meta['recipients'];
        $eventName = $this->eventNames[$eventId] ?? null;
        if ($eventName === null) {
            return $this->translator->trans('profile_social.activity_admin_event_announced_deleted', ['%count%' => $recipients]);
        }

        return $this->translator->trans('profile_social.activity_admin_event_announced', ['%event%' => $eventName, '%count%' => $recipients]);
    }
}
