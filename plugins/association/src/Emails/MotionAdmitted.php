<?php declare(strict_types=1);

namespace Plugin\Association\Emails;

use Override;
use Plugin\Association\Entity\Motion;

readonly class MotionAdmitted extends AbstractMotion
{
    public const string IDENTIFIER = 'association_motion_admitted';

    #[Override]
    public function getIdentifier(): string
    {
        return self::IDENTIFIER;
    }

    #[Override]
    public function getTriggerLabel(): string
    {
        return 'association_email.trigger_motion_admitted';
    }

    #[Override]
    protected function detail(Motion $motion, array $context, string $locale): string
    {
        $item = $motion->getAgendaItem();
        $supplement = $item !== null && $item->isSupplement();
        $key = $supplement ? 'association_email.motion_admitted_supplement' : 'association_email.motion_admitted_invitation';
        $assembly = (string) $motion->getAssembly()?->getTitle();

        return $this->translator->trans($key, ['%assembly%' => $assembly], null, $locale);
    }

    #[Override]
    protected function mockDetailKey(): string
    {
        return 'association_email.motion_admitted_invitation';
    }
}
