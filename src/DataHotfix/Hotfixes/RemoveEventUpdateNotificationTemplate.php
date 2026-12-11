<?php declare(strict_types=1);

namespace App\DataHotfix\Hotfixes;

use App\DataHotfix\DataHotfixInterface;
use Module\Email\Contract\TemplatesInterface;
use Override;

readonly class RemoveEventUpdateNotificationTemplate implements DataHotfixInterface
{
    public function __construct(
        private TemplatesInterface $templates,
    ) {}

    #[Override]
    public function getIdentifier(): string
    {
        return '2026_12_11_remove_event_update_notification_template';
    }

    #[Override]
    public function execute(): void
    {
        $this->templates->remove('event_update_notification');
    }
}
