<?php declare(strict_types=1);

namespace App\Service\Cms;

use App\EntityActionInterface;
use App\Enum\EntityAction;

readonly class CacheInvalidationHandler implements EntityActionInterface
{
    public function __construct(
        private CmsService $cmsService,
    ) {}

    public function onEntityAction(EntityAction $action, int $entityId): void
    {
        match ($action) {
            EntityAction::CreateCms, EntityAction::UpdateCms, EntityAction::DeleteCms => $this->invalidateCmsAndMenus($entityId),
            EntityAction::UpdateCmsBlock => $this->cmsService->invalidatePage($entityId),
            EntityAction::CreateEvent, EntityAction::UpdateEvent, EntityAction::DeleteEvent => $this->cmsService->invalidateEventTeasers(),
            EntityAction::UpdateImage => $this->cmsService->invalidateImage($entityId),
            default => null,
        };
    }

    private function invalidateCmsAndMenus(int $entityId): void
    {
        $this->cmsService->invalidatePage($entityId);
        $this->cmsService->invalidateMenuCaches();
    }
}
