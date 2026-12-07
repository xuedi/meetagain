<?php declare(strict_types=1);

namespace Plugin\Association\Emails;

use Override;
use Plugin\Association\Entity\Motion;

readonly class MotionReceived extends AbstractMotion
{
    public const string IDENTIFIER = 'association_motion_received';

    public const string TIMELY = 'timely';
    public const string LATE = 'late';
    public const string URGENT = 'urgent';
    public const string INBOX = 'inbox';

    #[Override]
    public function getIdentifier(): string
    {
        return self::IDENTIFIER;
    }

    #[Override]
    public function getTriggerLabel(): string
    {
        return 'association_email.trigger_motion_received';
    }

    #[Override]
    protected function detail(Motion $motion, array $context, string $locale): string
    {
        $deadline = (string) ($context['deadline'] ?? self::INBOX);
        $assembly = (string) $motion->getAssembly()?->getTitle();

        return $this->translator->trans('association_email.motion_received_' . $deadline, ['%assembly%' => $assembly], null, $locale);
    }

    #[Override]
    protected function mockDetailKey(): string
    {
        return 'association_email.motion_received_' . self::TIMELY;
    }
}
