<?php declare(strict_types=1);

namespace Tests\Unit\Service\Media;

use App\Entity\Image;
use App\EntityActionDispatcher;
use App\EntityActionInterface;
use App\Enum\EntityAction;
use App\Enum\ImageFitMode;
use App\Enum\ImageType;
use App\Repository\ImageLocationRepository;
use App\Repository\ImageRepository;
use App\Service\Media\ImageLocationService;
use App\Service\Media\ImageService;
use App\Service\Media\ImageTypes\ImageTypeDefinitionInterface;
use App\Service\Media\ImageTypes\ImageTypeRegistry;
use App\Service\Media\MetadataStripper;
use App\Service\Media\ThumbnailSizeFormat;
use Doctrine\ORM\EntityManagerInterface;
use Imagick;
use ImagickPixel;
use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionProperty;

class ImageServiceRotateTest extends TestCase
{
    private const int FREE = ImageTypeDefinitionInterface::FREE_AXIS;

    private Filesystem $images;
    private Filesystem $thumbnails;

    protected function setUp(): void
    {
        $this->images = new Filesystem(new InMemoryFilesystemAdapter());
        $this->thumbnails = new Filesystem(new InMemoryFilesystemAdapter());
    }

    public function testRotateTurnsTheOriginalAndRebuildsEveryUsageUnderANewName(): void
    {
        // Arrange
        $image = $this->storedImage(7, 'before', 400, 200);
        $this->thumbnails->write('before_h100.webp', 'thumbnail');
        $this->thumbnails->write('before_h120.webp', 'thumbnail');
        $handler = new class implements EntityActionInterface {
            /** @var list<array{EntityAction, int}> */
            public array $received = [];

            public function onEntityAction(EntityAction $action, int $entityId): void
            {
                $this->received[] = [$action, $entityId];
            }
        };
        $subject = $this->createService($image, new EntityActionDispatcher([$handler]));

        // Act
        $subject->rotate($image);

        // Assert
        $after = $image->getHash();
        self::assertNotSame('before', $after);
        self::assertFalse($this->images->fileExists('before.png'));
        self::assertFalse($this->thumbnails->fileExists('before_h100.webp'));
        self::assertFalse($this->thumbnails->fileExists('before_h120.webp'));
        self::assertSame([200, 400], $this->dimensions($this->images->read($after . '.png')));
        self::assertSame([50, 100], $this->dimensions($this->thumbnails->read($after . '_h100.webp')));
        self::assertSame([60, 120], $this->dimensions($this->thumbnails->read($after . '_h120.webp')));
        self::assertSame([[EntityAction::UpdateImage, 7]], $handler->received);
    }

    public function testARotatedImageStaysRotatedWhenItsRenditionsAreRebuilt(): void
    {
        // Arrange
        $image = $this->storedImage(7, 'before', 400, 200);
        $subject = $this->createService($image);
        $subject->rotate($image);
        $this->thumbnails->delete($image->getHash() . '_h100.webp');
        $this->thumbnails->delete($image->getHash() . '_h120.webp');

        // Act
        $subject->regenerateAllThumbnails();

        // Assert
        self::assertSame([50, 100], $this->dimensions($this->thumbnails->read($image->getHash() . '_h100.webp')));
        self::assertSame([60, 120], $this->dimensions($this->thumbnails->read($image->getHash() . '_h120.webp')));
    }

    public function testRotateLeavesAnUnreadableImageUntouched(): void
    {
        // Arrange
        $image = $this->unsavedImage();
        $before = $image->getHash();
        $this->images->write($before . '.png', 'not an image');
        $subject = $this->createFailingService();

        // Act
        $subject->rotate($image);

        // Assert
        self::assertSame($before, $image->getHash());
        self::assertTrue($this->images->fileExists($before . '.png'));
    }

    public function testRotateWithoutAnOriginalChangesNothing(): void
    {
        // Arrange
        $image = $this->unsavedImage();
        $subject = $this->createFailingService();

        // Act
        $subject->rotate($image);

        // Assert
        self::assertSame([], $this->images->listContents('', true)->toArray());
    }

    private function createService(Image $image, ?EntityActionDispatcher $dispatcher = null): ImageService
    {
        $imageRepo = $this->createStub(ImageRepository::class);
        $imageRepo->method('findAll')->willReturn([$image]);
        $imageRepo
            ->method('replaceFile')
            ->willReturnCallback(static function (int $id, string $hash) use ($image): void {
                $image->setHash($hash);
            });
        $locations = $this->createStub(ImageLocationRepository::class);
        $locations->method('findTypesPerImageId')->willReturn([(int) $image->getId() => [ImageType::GroupLogo]]);
        $registry = new ImageTypeRegistry([
            $this->definition(ImageType::GroupPreview, [self::FREE, 100]),
            $this->definition(ImageType::GroupLogo, [self::FREE, 120]),
        ], new ThumbnailSizeFormat());

        return $this->service($imageRepo, $registry, $locations, $this->createStub(LoggerInterface::class), $dispatcher ?? new EntityActionDispatcher([]));
    }

    private function createFailingService(): ImageService
    {
        $imageRepo = $this->createMock(ImageRepository::class);
        $imageRepo->expects($this->never())->method('replaceFile');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error');

        return $this->service(
            $imageRepo,
            $this->createStub(ImageTypeRegistry::class),
            $this->createStub(ImageLocationRepository::class),
            $logger,
            new EntityActionDispatcher([]),
        );
    }

    private function service(
        ImageRepository $imageRepo,
        ImageTypeRegistry $registry,
        ImageLocationRepository $locations,
        LoggerInterface $logger,
        EntityActionDispatcher $dispatcher,
    ): ImageService {
        return new ImageService(
            $imageRepo,
            $this->createStub(EntityManagerInterface::class),
            $registry,
            new ThumbnailSizeFormat(),
            $this->images,
            $this->thumbnails,
            $logger,
            $this->createStub(ImageLocationService::class),
            $locations,
            new MetadataStripper(),
            $dispatcher,
        );
    }

    private function storedImage(int $id, string $hash, int $width, int $height): Image
    {
        $image = $this->unsavedImage();
        new ReflectionProperty(Image::class, 'id')->setValue($image, $id);
        $image->setHash($hash);
        $image->setType(ImageType::GroupPreview);

        $imagick = new Imagick();
        $imagick->newImage($width, $height, new ImagickPixel('red'));
        $imagick->setImageFormat('png');
        $this->images->write($hash . '.png', $imagick->getImageBlob());

        return $image;
    }

    private function unsavedImage(): Image
    {
        $image = new Image();
        $image->setExtension('png');
        $image->setMimeType('image/png');
        $image->setType(ImageType::ProfilePicture);

        return $image;
    }

    /**
     * @param array{0: int, 1: int} $size
     */
    private function definition(ImageType $type, array $size): ImageTypeDefinitionInterface
    {
        $definition = $this->createStub(ImageTypeDefinitionInterface::class);
        $definition->method('getType')->willReturn($type);
        $definition->method('thumbnailSizes')->willReturn([$size]);
        $definition->method('fitMode')->willReturn(ImageFitMode::Fit);

        return $definition;
    }

    /**
     * @return array{int, int}
     */
    private function dimensions(string $content): array
    {
        $imagick = new Imagick();
        $imagick->pingImageBlob($content);

        return [$imagick->getImageWidth(), $imagick->getImageHeight()];
    }
}
