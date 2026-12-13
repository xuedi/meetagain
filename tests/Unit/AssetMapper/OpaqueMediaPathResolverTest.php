<?php declare(strict_types=1);

namespace Tests\Unit\AssetMapper;

use App\AssetMapper\OpaqueMediaPathResolver;
use PHPUnit\Framework\TestCase;
use Symfony\Component\AssetMapper\AssetMapperRepository;

class OpaqueMediaPathResolverTest extends TestCase
{
    private OpaqueMediaPathResolver $resolver;

    protected function setUp(): void
    {
        $repository = $this->createStub(AssetMapperRepository::class);
        $repository->method('find')->willReturnCallback(static fn(string $logicalPath): ?string => $logicalPath === 'js/event-details.js'
            ? '/app/assets/js/event-details.js'
            : null);
        $this->resolver = new OpaqueMediaPathResolver($repository);
    }

    public function testResolvesImageToOpaqueMediaUrl(): void
    {
        // Arrange
        $logicalPath = 'images/logo.png';

        // Act
        $result = $this->resolver->resolvePublicPath($logicalPath);

        // Assert
        $this->assertStringStartsWith('/media/', $result);
        $this->assertStringEndsWith('.png', $result);
    }

    public function testHashIsDeterministic(): void
    {
        // Arrange
        $logicalPath = 'images/logo.png';

        // Act
        $first = $this->resolver->resolvePublicPath($logicalPath);
        $second = $this->resolver->resolvePublicPath($logicalPath);

        // Assert
        $this->assertSame($first, $second);
    }

    public function testDifferentPathsProduceDifferentHashes(): void
    {
        // Arrange
        $pathA = 'images/logo.png';
        $pathB = 'images/banner.png';

        // Act
        $urlA = $this->resolver->resolvePublicPath($pathA);
        $urlB = $this->resolver->resolvePublicPath($pathB);

        // Assert
        $this->assertNotSame($urlA, $urlB);
    }

    public function testHashLengthIsCorrect(): void
    {
        // Arrange
        $logicalPath = 'images/logo.png';

        // Act
        $hash = $this->resolver->hashLogicalPath($logicalPath);

        // Assert
        $this->assertSame(OpaqueMediaPathResolver::HASH_LENGTH, strlen($hash));
    }

    public function testJsFileResolvesToOpaqueMediaUrl(): void
    {
        // Arrange
        $logicalPath = 'js/event-details.js';

        // Act
        $result = $this->resolver->resolvePublicPath($logicalPath);

        // Assert
        $this->assertStringStartsWith('/media/', $result);
        $this->assertStringEndsWith('.js', $result);
    }

    public function testMjsExtensionIsNormalizedToJs(): void
    {
        // Arrange
        $logicalPath = 'js/module.mjs';

        // Act
        $result = $this->resolver->resolvePublicPath($logicalPath);

        // Assert
        $this->assertStringEndsWith('.js', $result);
        $this->assertStringStartsWith('/media/', $result);
    }

    public function testMapFileKeepsMapExtension(): void
    {
        // Arrange
        $logicalPath = 'js/app.js.map';

        // Act
        $result = $this->resolver->resolvePublicPath($logicalPath);

        // Assert
        $this->assertStringStartsWith('/media/', $result);
        $this->assertStringEndsWith('.map', $result);
    }

    public function testMissingExtensionFallsToBin(): void
    {
        // Arrange
        $logicalPath = 'data/somefile';

        // Act
        $result = $this->resolver->resolvePublicPath($logicalPath);

        // Assert
        $this->assertStringEndsWith('.bin', $result);
    }

    public function testScssExtensionIsNormalizedToCss(): void
    {
        // Arrange
        $logicalPath = 'styles/app.scss';

        // Act
        $result = $this->resolver->resolvePublicPath($logicalPath);

        // Assert
        $this->assertStringEndsWith('.css', $result);
        $this->assertStringStartsWith('/media/', $result);
    }

    public function testDigestedPathKeepsStableNameAndCarriesDigestAsVersion(): void
    {
        // Arrange
        $stableUrl = $this->resolver->resolvePublicPath('styles/app.scss');

        // Act
        $result = $this->resolver->resolvePublicPath('styles/app-AbC1_-9.scss');

        // Assert
        $this->assertSame($stableUrl . '?v=AbC1_-9', $result);
    }

    public function testTwoDigestsOfOneFileShareTheNameAndDifferInVersion(): void
    {
        // Arrange
        $before = 'styles/app-AbC1234.scss';
        $after = 'styles/app-XyZ9876.scss';

        // Act
        [$nameBefore, $queryBefore] = explode('?', $this->resolver->resolvePublicPath($before));
        [$nameAfter, $queryAfter] = explode('?', $this->resolver->resolvePublicPath($after));

        // Assert
        $this->assertSame($nameBefore, $nameAfter);
        $this->assertSame('v=AbC1234', $queryBefore);
        $this->assertSame('v=XyZ9876', $queryAfter);
    }

    public function testPathWithoutDigestHasNoVersion(): void
    {
        // Arrange
        $logicalPath = 'vendor/lib/lib-abc1234567.digested.js';

        // Act
        $result = $this->resolver->resolvePublicPath($logicalPath);

        // Assert
        $this->assertStringNotContainsString('?', $result);
    }

    public function testFileNameIsTheHashOfTheStableLogicalPath(): void
    {
        // Arrange
        $expected = '/media/' . $this->resolver->hashLogicalPath('styles/app.scss') . '.css';

        // Act
        $result = $this->resolver->resolvePublicPath('styles/app-AbC1234.scss');

        // Assert
        $this->assertSame($expected, strtok($result, '?'));
    }

    public function testRealFileNameEndingInSevenLettersIsNotTakenForADigest(): void
    {
        // Arrange
        $undigested = 'js/event-details.js';
        $digested = 'js/event-details-AbC1234.js';

        // Act
        $plain = $this->resolver->resolvePublicPath($undigested);
        $versioned = $this->resolver->resolvePublicPath($digested);

        // Assert
        $this->assertSame('/media/' . $this->resolver->hashLogicalPath($undigested) . '.js', $plain);
        $this->assertSame($plain . '?v=AbC1234', $versioned);
    }
}
