<?php declare(strict_types=1);

namespace Plugin\Association;

use App\Enum\EventTileLocation;
use App\Enum\WarmCacheType;
use App\Plugin;
use App\ValueObject\LinkCollection;
use Override;

class Kernel implements Plugin
{
    public const string KEY = 'association';

    #[Override]
    public function getPluginKey(): string
    {
        return self::KEY;
    }

    #[Override]
    public function getLinkCollection(): LinkCollection
    {
        return LinkCollection::empty();
    }

    #[Override]
    public function getEventTile(int $eventId, EventTileLocation $location): ?string
    {
        return null;
    }

    #[Override]
    public function getFooterAbout(): ?string
    {
        return null;
    }

    #[Override]
    public function getEventListItemTags(int $eventId): array
    {
        return [];
    }

    #[Override]
    public function warmCache(WarmCacheType $type, array $ids): void {}

    #[Override]
    public function getStylesheets(): array
    {
        return [];
    }

    #[Override]
    public function getJavascripts(): array
    {
        return [];
    }
}
