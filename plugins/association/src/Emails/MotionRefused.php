<?php declare(strict_types=1);

namespace Plugin\Association\Emails;

use Override;
use Plugin\Association\Entity\Motion;

readonly class MotionRefused extends AbstractMotion
{
    public const string IDENTIFIER = 'association_motion_refused';

    #[Override]
    public function getIdentifier(): string
    {
        return self::IDENTIFIER;
    }

    #[Override]
    public function getTriggerLabel(): string
    {
        return 'association_email.trigger_motion_refused';
    }

    #[Override]
    protected function detail(Motion $motion, array $context, string $locale): string
    {
        return (string) $motion->getRefusalReason();
    }

    #[Override]
    protected function mockDetailKey(): string
    {
        return 'association_email.motion_refused_mock_reason';
    }
}
