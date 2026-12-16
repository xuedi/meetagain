<?php declare(strict_types=1);

namespace App\Twig;

use App\Entity\Event;
use App\Filter\Event\DetailVisibility;
use Twig\Extension\RuntimeExtensionInterface;

final readonly class EventDetailRuntime implements RuntimeExtensionInterface
{
    public function __construct(
        private DetailVisibility $detailVisibility,
    ) {}

    public function isVisible(Event $event): bool
    {
        return $this->detailVisibility->isVisible($event);
    }
}
