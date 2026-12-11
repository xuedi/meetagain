<?php declare(strict_types=1);

namespace App\DataHotfix\Hotfixes;

use App\DataHotfix\DataHotfixInterface;
use App\Enum\EmailType;
use Module\Email\Contract\TemplatesInterface;
use Override;

readonly class ResetEventReminderTemplate implements DataHotfixInterface
{
    public function __construct(
        private TemplatesInterface $templates,
    ) {}

    #[Override]
    public function getIdentifier(): string
    {
        return '2026_12_11_reset_event_reminder_template';
    }

    #[Override]
    public function execute(): void
    {
        $this->templates->resetToDefault(EmailType::EventReminder->value);
    }
}
