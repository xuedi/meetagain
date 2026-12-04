<?php declare(strict_types=1);

namespace App\Tests\Unit\Service\Media;

use App\Entity\Image;
use App\Filter\Attribution\ImageAttributionFilterService;
use App\Repository\ImageRepository;
use App\Service\Media\ImageAttributionService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

class ImageAttributionServiceTest extends TestCase
{
    public function testVisibleAttributedImagesPassesFilterResultToRepository(): void
    {
        // Arrange
        $image = new Image();
        $filterService = $this->createStub(ImageAttributionFilterService::class);
        $filterService->method('getVisibleImageIdFilter')->willReturn([1, 2]);

        $repository = $this->createMock(ImageRepository::class);
        $repository->expects($this->once())->method('findAttributed')->with([1, 2])->willReturn([$image]);

        $service = $this->service($repository, $filterService);

        // Act
        $result = $service->getVisibleAttributedImages();

        // Assert
        static::assertSame([$image], $result);
    }

    public function testHasAnyDelegatesToRepositoryWithFilter(): void
    {
        // Arrange
        $filterService = $this->createStub(ImageAttributionFilterService::class);
        $filterService->method('getVisibleImageIdFilter')->willReturn(null);

        $repository = $this->createMock(ImageRepository::class);
        $repository->expects($this->once())->method('hasAttributed')->with(null)->willReturn(true);

        $service = $this->service($repository, $filterService);

        // Act
        $result = $service->hasAny();

        // Assert
        static::assertTrue($result);
    }

    public function testTheFilterChainRunsOnceEvenWhenBothReadersAreCalled(): void
    {
        // Arrange
        $filterService = $this->createMock(ImageAttributionFilterService::class);
        $filterService->expects($this->once())->method('getVisibleImageIdFilter')->willReturn([1, 2]);

        $repository = $this->createStub(ImageRepository::class);
        $repository->method('hasAttributed')->willReturn(true);
        $repository->method('findAttributed')->willReturn([]);

        $service = $this->service($repository, $filterService);

        // Act
        $service->hasAny();
        $service->hasAny();
        $service->getVisibleAttributedImages();

        // Assert
        static::assertTrue($service->hasAny());
    }

    public function testTheAnswerIsAskedOfTheDatabaseOnlyOncePerRequest(): void
    {
        // Arrange
        $repository = $this->createMock(ImageRepository::class);
        $repository->expects($this->once())->method('hasAttributed')->willReturn(true);

        $filterService = $this->createStub(ImageAttributionFilterService::class);
        $filterService->method('getVisibleImageIdFilter')->willReturn([1, 2]);

        $service = $this->service($repository, $filterService);

        // Act
        $first = $service->hasAny();
        $second = $service->hasAny();

        // Assert
        static::assertTrue($first);
        static::assertTrue($second);
    }

    public function testASecondRequestInTheSameScopeReadsTheCachedAnswer(): void
    {
        // Arrange
        $repository = $this->createMock(ImageRepository::class);
        $repository->expects($this->once())->method('hasAttributed')->willReturn(true);

        $filterService = $this->filterService([1, 2], 'club');
        $cache = $this->cache();

        // Act
        $first = $this->service($repository, $filterService, $cache)->hasAny();
        $second = $this->service($repository, $filterService, $cache)->hasAny();

        // Assert
        static::assertTrue($first);
        static::assertTrue($second);
    }

    public function testAnotherScopeOnTheSameHostGetsItsOwnAnswer(): void
    {
        // Arrange
        $repository = $this->createMock(ImageRepository::class);
        $repository->expects($this->exactly(2))->method('hasAttributed')->willReturnOnConsecutiveCalls(true, false);

        $cache = $this->cache();

        // Act
        $inClub = $this->service($repository, $this->filterService([1, 2], 'club'), $cache)->hasAny();
        $inOther = $this->service($repository, $this->filterService([3], 'other'), $cache)->hasAny();

        // Assert
        static::assertTrue($inClub);
        static::assertFalse($inOther);
    }

    public function testInvalidatingMakesTheNextRequestAskAgain(): void
    {
        // Arrange
        $repository = $this->createMock(ImageRepository::class);
        $repository->expects($this->exactly(2))->method('hasAttributed')->willReturnOnConsecutiveCalls(false, true);

        $filterService = $this->filterService([1, 2], 'club');
        $cache = $this->cache();

        $before = $this->service($repository, $filterService, $cache);
        $before->hasAny();

        // Act
        $before->invalidate();
        $after = $this->service($repository, $filterService, $cache)->hasAny();

        // Assert
        static::assertTrue($after);
    }

    private function service(
        ImageRepository $repository,
        ImageAttributionFilterService $filterService,
        ?TagAwareCacheInterface $cache = null,
    ): ImageAttributionService {
        return new ImageAttributionService($repository, $filterService, $cache ?? $this->cache());
    }

    /**
     * @param array<int>|null $visibleIds
     */
    private function filterService(?array $visibleIds, string $scope): ImageAttributionFilterService
    {
        $filterService = $this->createStub(ImageAttributionFilterService::class);
        $filterService->method('getVisibleImageIdFilter')->willReturn($visibleIds);
        $filterService->method('getCacheScope')->willReturn($scope);

        return $filterService;
    }

    private function cache(): TagAwareCacheInterface
    {
        return new TagAwareAdapter(new ArrayAdapter());
    }
}
