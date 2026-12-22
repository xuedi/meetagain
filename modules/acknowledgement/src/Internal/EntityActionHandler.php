<?php declare(strict_types=1);

namespace Module\Acknowledgement\Internal;

use App\EntityActionInterface;
use App\Enum\EntityAction;
use Module\Acknowledgement\Internal\Repository\PageRepository;
use Module\Acknowledgement\Internal\Repository\RecordRepository;
use Override;
use Symfony\Component\Clock\ClockInterface;

final readonly class EntityActionHandler implements EntityActionInterface
{
    public function __construct(
        private PageRepository $pages,
        private RecordRepository $records,
        private ClockInterface $clock,
    ) {}

    #[Override]
    public function onEntityAction(EntityAction $action, int $entityId): void
    {
        match ($action) {
            EntityAction::EraseUser => $this->records->deleteForUser($entityId),
            EntityAction::UpdateCms, EntityAction::UpdateCmsBlock => $this->pages->stampEdited($entityId, $this->clock->now()),
            default => null,
        };
    }
}
