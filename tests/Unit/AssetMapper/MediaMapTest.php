<?php declare(strict_types=1);

namespace Tests\Unit\AssetMapper;

use App\AssetMapper\MediaMap;
use App\AssetMapper\OpaqueMediaPathResolver;
use PHPUnit\Framework\TestCase;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\AssetMapper\AssetMapperRepository;
use Symfony\Component\AssetMapper\MappedAsset;

class MediaMapTest extends TestCase
{
    public function testBuildReturnsHashToLogicalPathMap(): void
    {
        // Arrange
        $assetA = new MappedAsset('images/logo.png', sourcePath: '/src/images/logo.png');
        $assetB = new MappedAsset('images/banner.webp', sourcePath: '/src/images/banner.webp');

        $assetMapper = $this->createStub(AssetMapperInterface::class);
        $assetMapper->method('allAssets')->willReturn([$assetA, $assetB]);

        $resolver = new OpaqueMediaPathResolver($this->createStub(AssetMapperRepository::class));
        $mediaMap = new MediaMap($assetMapper, $resolver);

        // Act
        $map = $mediaMap->build();

        // Assert
        $expectedHashA = $resolver->hashLogicalPath('images/logo.png');
        $expectedHashB = $resolver->hashLogicalPath('images/banner.webp');

        $this->assertArrayHasKey($expectedHashA, $map);
        $this->assertArrayHasKey($expectedHashB, $map);
        $this->assertSame('images/logo.png', $map[$expectedHashA]);
        $this->assertSame('images/banner.webp', $map[$expectedHashB]);
    }

    public function testBuildReturnsEmptyMapWhenNoAssets(): void
    {
        // Arrange
        $assetMapper = $this->createStub(AssetMapperInterface::class);
        $assetMapper->method('allAssets')->willReturn([]);

        $resolver = new OpaqueMediaPathResolver($this->createStub(AssetMapperRepository::class));
        $mediaMap = new MediaMap($assetMapper, $resolver);

        // Act & Assert
        $this->assertSame([], $mediaMap->build());
    }
}
