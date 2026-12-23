<?php declare(strict_types=1);

namespace Tests\Unit\Service;

use App\Enum\EntityAction;
use App\Service\Cms\CacheInvalidationHandler;
use App\Service\Cms\CmsService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CacheInvalidationHandlerTest extends TestCase
{
    #[DataProvider('provideCmsInvalidationActions')]
    public function testOnEntityActionInvalidatesCmsPageAndMenus(EntityAction $action): void
    {
        // Arrange
        $cmsServiceMock = $this->createMock(CmsService::class);
        $cmsServiceMock->expects($this->once())->method('invalidatePage')->with(7);
        $cmsServiceMock->expects($this->once())->method('invalidateMenuCaches');

        $handler = new CacheInvalidationHandler($cmsServiceMock);

        // Act
        $handler->onEntityAction($action, 7);

        // Assert
    }

    public static function provideCmsInvalidationActions(): iterable
    {
        yield 'CreateCms triggers invalidation' => [EntityAction::CreateCms];
        yield 'UpdateCms triggers invalidation' => [EntityAction::UpdateCms];
        yield 'DeleteCms triggers invalidation' => [EntityAction::DeleteCms];
    }

    public function testOnEntityActionIgnoresUnrelatedActions(): void
    {
        // Arrange
        $cmsServiceMock = $this->createMock(CmsService::class);
        $cmsServiceMock->expects($this->never())->method('invalidatePage');
        $cmsServiceMock->expects($this->never())->method('invalidateMenuCaches');

        $handler = new CacheInvalidationHandler($cmsServiceMock);

        // Act
        $handler->onEntityAction(EntityAction::CreateUser, 7);

        // Assert
    }

    #[DataProvider('provideEventActions')]
    public function testAnEventChangeInvalidatesEveryEventTeaserPageAndNothingElse(EntityAction $action): void
    {
        // Arrange
        $cmsServiceMock = $this->createMock(CmsService::class);
        $cmsServiceMock->expects($this->once())->method('invalidateEventTeasers');
        $cmsServiceMock->expects($this->never())->method('invalidatePage');
        $cmsServiceMock->expects($this->never())->method('invalidateMenuCaches');

        $handler = new CacheInvalidationHandler($cmsServiceMock);

        // Act
        $handler->onEntityAction($action, 7);

        // Assert
    }

    public static function provideEventActions(): iterable
    {
        yield 'CreateEvent' => [EntityAction::CreateEvent];
        yield 'UpdateEvent' => [EntityAction::UpdateEvent];
        yield 'DeleteEvent' => [EntityAction::DeleteEvent];
    }

    public function testOnEntityActionInvalidatesPageOnlyForBlockUpdate(): void
    {
        // Arrange
        $cmsServiceMock = $this->createMock(CmsService::class);
        $cmsServiceMock->expects($this->once())->method('invalidatePage')->with(7);
        $cmsServiceMock->expects($this->never())->method('invalidateMenuCaches');

        $handler = new CacheInvalidationHandler($cmsServiceMock);

        // Act
        $handler->onEntityAction(EntityAction::UpdateCmsBlock, 7);

        // Assert
    }

    public function testAnAltChangeInvalidatesThePagesShowingTheImage(): void
    {
        // Arrange
        $cmsServiceMock = $this->createMock(CmsService::class);
        $cmsServiceMock->expects($this->once())->method('invalidateImage')->with(7);
        $cmsServiceMock->expects($this->never())->method('invalidatePage');

        $handler = new CacheInvalidationHandler($cmsServiceMock);

        // Act
        $handler->onEntityAction(EntityAction::UpdateImage, 7);

        // Assert
    }
}
