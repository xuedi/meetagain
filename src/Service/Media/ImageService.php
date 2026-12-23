<?php declare(strict_types=1);

namespace App\Service\Media;

use App\Entity\Event;
use App\Entity\Image;
use App\Entity\User;
use App\EntityActionDispatcher;
use App\Enum\EntityAction;
use App\Enum\ImageFitMode;
use App\Enum\ImageType;
use App\Repository\ImageLocationRepository;
use App\Repository\ImageRepository;
use App\Service\Media\ImageTypes\ImageTypeDefinitionInterface;
use App\Service\Media\ImageTypes\ImageTypeRegistry;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Imagick;
use ImagickException;
use ImagickPixel;
use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Mime\MimeTypes;

readonly class ImageService
{
    public const array ACCEPTED_MIME_TYPES = [
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/webp',
        'image/avif',
        'image/heic',
        'image/heif',
    ];

    public const array MIME_ALIASES = [
        'image/jpg' => 'image/jpeg',
        'image/pjpeg' => 'image/jpeg',
        'image/x-png' => 'image/png',
        'image/heic-sequence' => 'image/heic',
        'image/heif-sequence' => 'image/heif',
    ];

    public const int MAX_PIXELS = 50_000_000;
    public const int MAX_EDGE = 16_000;
    public const int MAX_UPLOAD_FILES = 20;

    private const int FREE_AXIS_CEILING = 2400;
    private const int PLACEHOLDER_FALLBACK_WIDTH = 800;
    private const int PLACEHOLDER_FALLBACK_HEIGHT = 600;
    private const array LOSSY_FORMATS = ['JPEG', 'HEIC', 'AVIF', 'WEBP'];
    private const int LOSSY_QUALITY = 90;

    public function __construct(
        private ImageRepository $imageRepo,
        private EntityManagerInterface $entityManager,
        private ImageTypeRegistry $imageTypeRegistry,
        private ThumbnailSizeFormat $thumbnailSizeFormat,
        #[Target('imageStorage')]
        private FilesystemOperator $imageStorage,
        #[Target('thumbnailStorage')]
        private FilesystemOperator $thumbnailStorage,
        private LoggerInterface $logger,
        private ImageLocationService $imageLocationService,
        private ImageLocationRepository $imageLocationRepo,
        private MetadataStripper $metadataStripper,
        private EntityActionDispatcher $entityActionDispatcher,
    ) {}

    public function findImage(int $id): ?Image
    {
        return $this->imageRepo->find($id);
    }

    /**
     * @return list<Image>
     */
    public function findFiltered(?ImageType $type, ?DateTimeImmutable $since): array
    {
        return $this->imageRepo->findFiltered($type, $since);
    }

    public function countFiltered(?ImageType $type, ?DateTimeImmutable $since): int
    {
        return $this->imageRepo->countFiltered($type, $since);
    }

    /**
     * @return Image[]
     */
    public function findEventUploads(User $uploader, ?int $eventId): array
    {
        return $this->imageRepo->findBy([
            'uploader' => $uploader,
            'event' => $eventId,
            'type' => ImageType::EventUpload,
        ]);
    }

    public function getEventList(User $user): array
    {
        return $this->imageRepo->getEventList($user);
    }

    public function exceedsPixelBound(string $path): bool
    {
        $size = is_file($path) ? getimagesize($path) : false;
        if ($size !== false) {
            return $this->exceedsBounds($size[0], $size[1]);
        }

        try {
            $imagick = new Imagick();
            $imagick->pingImage($path);
            $exceeds = $this->exceedsBounds($imagick->getImageWidth(), $imagick->getImageHeight());
            $imagick->clear();
        } catch (ImagickException) {
            return false;
        }

        return $exceeds;
    }

    public function upload(UploadedFile $imageData, User $user, ImageType $type, ?string $name = null): ?Image
    {
        if ($this->exceedsPixelBound($imageData->getPathname())) {
            throw new RuntimeException('The uploaded image has too many pixels.');
        }

        $mimeType = $this->detectMimeType($imageData);
        $extension = $this->detectExtension($imageData, $mimeType);
        $content = $this->metadataStripper->strip((string) $imageData->getContent());

        $image = new Image();
        if ($name !== null) {
            $image->setHash($name);
        }
        $image->setMimeType($mimeType);
        $image->setExtension($extension);
        $image->setType($type);
        $image->setSize(strlen($content));
        $image->setCreatedAt(new DateTimeImmutable());
        $image->setUploader($user);

        $this->imageStorage->write($this->sourceKey($image), $content);
        $this->entityManager->persist($image);
        if ($user->getId() !== null) {
            $this->entityManager->flush();
        }

        return $image;
    }

    /**
     * @param UploadedFile[] $files
     */
    public function uploadForEvent(Event $event, array $files, User $user): int
    {
        $newImages = [];
        foreach ($files as $uploadedFile) {
            $image = $this->upload($uploadedFile, $user, ImageType::EventUpload);
            $this->entityManager->persist($image);
            $this->entityManager->flush();
            $event->addImage($image);
            $this->createThumbnails($image, ImageType::EventUpload);
            $newImages[] = $image;
        }
        $this->entityManager->persist($event);
        $this->entityManager->flush();

        foreach ($newImages as $image) {
            $this->imageLocationService->addLocation($image->getId(), ImageType::EventUpload, $event->getId());
        }

        return count($newImages);
    }

    public function removeIfOrphaned(Image $image): bool
    {
        if ($this->imageLocationRepo->findByImageId((int) $image->getId()) !== []) {
            return false;
        }

        $this->entityManager->createQuery('DELETE App\Entity\ImageReport r WHERE r.image = :image')->setParameter('image', $image)->execute();

        $hash = (string) $image->getHash();
        $source = $this->sourceKey($image);
        $this->entityManager->remove($image);
        $this->entityManager->flush();

        $this->imageStorage->delete($source);
        foreach (array_keys($this->imageTypeRegistry->getThumbnailSizeList()) as $token) {
            $this->thumbnailStorage->delete(sprintf('%s_%s.webp', $hash, $token));
        }

        return true;
    }

    /**
     * @param list<Image> $images
     */
    public function replaceWithPlaceholders(array $images): int
    {
        $typesByImageId = $this->imageLocationRepo->findTypesPerImageId();
        foreach ($images as $image) {
            $id = (int) $image->getId();
            $content = $this->placeholderPng($id, $image->getType());
            $oldHash = (string) $image->getHash();
            $oldSource = $this->sourceKey($image);

            $this->imageStorage->write($oldHash . '.png', $content);
            $this->imageRepo->replaceFile($id, $oldHash, 'image/png', 'png', strlen($content));
            if ($oldSource !== $oldHash . '.png') {
                $this->imageStorage->delete($oldSource);
            }
            foreach ($this->usedTypes($image, $typesByImageId) as $type) {
                foreach ($this->imageTypeRegistry->getThumbnailSizes($type) as [$width, $height]) {
                    $this->thumbnailStorage->delete(sprintf('%s_%s.webp', $oldHash, $this->thumbnailSizeFormat->format($width, $height)));
                }
            }
        }

        return count($images);
    }

    public function createThumbnails(Image $image, ?ImageType $imageType = null): int
    {
        $imageType ??= $image->getType();
        $fitMode = $this->imageTypeRegistry->getFitMode($imageType);
        $missing = [];
        foreach ($this->imageTypeRegistry->getThumbnailSizes($imageType) as [$width, $height]) {
            $target = $this->thumbnailKey($image, $width, $height);
            if (!$this->thumbnailStorage->fileExists($target)) {
                $missing[$target] = [$width, $height];
            }
        }
        if ($missing === []) {
            return 0;
        }

        $source = $this->localCopy($image);
        if ($source === null) {
            return 0;
        }

        $cnt = 0;
        try {
            foreach ($missing as $target => [$width, $height]) {
                try {
                    $imagick = new Imagick();
                    $imagick->readImage($source);
                    $imagick->setImageCompressionQuality(90);
                    $imagick->autoOrient();
                    $this->scaleThumbnail($imagick, $width, $height, $fitMode, $target);
                    $imagick->stripImage();
                    $imagick->setFormat('webp');
                    $this->thumbnailStorage->write($target, $imagick->getImageBlob());
                    ++$cnt;
                } catch (ImagickException $e) {
                    $this->logger->error(sprintf("Error creating thumbnail '%s': %s", $target, $e->getMessage()));
                }
            }
        } finally {
            unlink($source);
        }

        return $cnt;
    }

    public function regenerateAllThumbnails(?ImageType $only = null): int
    {
        return $this->regenerateThumbnailsOf($this->imageRepo->findAll(), $only);
    }

    /**
     * @return array{created: int, lastImageId: ?int} lastImageId is null once the batch reached the last image
     */
    public function regenerateThumbnailsAfter(?int $afterId, int $limit, ?ImageType $only = null): array
    {
        $images = $this->imageRepo->findAfterId($afterId, $limit);
        $lastImageId = $images === [] || count($images) < $limit ? null : (int) $images[array_key_last($images)]->getId();

        return ['created' => $this->regenerateThumbnailsOf($images, $only), 'lastImageId' => $lastImageId];
    }

    public function rotate(Image $image): void
    {
        $content = $this->readOriginal($image);
        if ($content === null) {
            $this->logger->error(sprintf("The original of image '%s' is missing from the storage.", $image->getHash()));

            return;
        }

        try {
            $rotated = $this->rotatedQuarterTurn($content);
        } catch (ImagickException $e) {
            $this->logger->error(sprintf("Error rotating image '%s': %s", $image->getHash(), $e->getMessage()));

            return;
        }

        $id = (int) $image->getId();
        $oldHash = (string) $image->getHash();
        $oldSource = $this->sourceKey($image);
        $newHash = bin2hex(random_bytes(Image::NAME_BYTES));

        $this->imageStorage->write($newHash . '.' . $image->getExtension(), $rotated);
        $this->imageRepo->replaceFile($id, $newHash, $image->getMimeType(), $image->getExtension(), strlen($rotated));
        $this->entityManager->refresh($image);

        $this->imageStorage->delete($oldSource);
        foreach (array_keys($this->imageTypeRegistry->getThumbnailSizeList()) as $token) {
            $this->thumbnailStorage->delete(sprintf('%s_%s.webp', $oldHash, $token));
        }

        $typesByImageId = $this->imageLocationRepo->findTypesPerImageId();
        foreach ($this->usedTypes($image, $typesByImageId) as $type) {
            $this->createThumbnails($image, $type);
        }

        $this->entityActionDispatcher->dispatch(EntityAction::UpdateImage, $id);
    }

    public function getStatistics(): array
    {
        $thumpFileList = [];
        $sizeListCount = $this->imageTypeRegistry->getThumbnailSizeList();
        foreach ($this->thumbnailFiles() as $file) {
            $thumpFileList[$file] = true;
            $size = $this->sizeTokenOf($file);
            if ($size === null) {
                continue;
            }
            $sizeListCount[$size] = ($sizeListCount[$size] ?? 0) + 1;
        }

        $imageTypes = [];
        foreach ($this->imageRepo->getFileList() as $type) {
            $imageTypes[$type->name] = ($imageTypes[$type->name] ?? 0) + 1;
        }

        $missingThumbnailsCount = 0;
        foreach ($this->requiredSizeTokensByHash() as $hash => $tokens) {
            foreach (array_keys($tokens) as $token) {
                if (isset($thumpFileList[sprintf('%s_%s.webp', $hash, $token)])) {
                    continue;
                }

                ++$missingThumbnailsCount;
            }
        }

        return [
            'imageCount' => $this->imageRepo->count(),
            'imageTypeList' => $imageTypes,
            'thumbnailSizeList' => $sizeListCount,
            'thumbnailCount' => count($thumpFileList),
            'thumbnailObsoleteCount' => count($this->getObsoleteThumbnails()),
            'thumbnailMissingCount' => $missingThumbnailsCount,
        ];
    }

    public function getObsoleteThumbnails(): array
    {
        $tokensByHash = $this->requiredSizeTokensByHash();

        $list = [];
        foreach ($this->thumbnailFiles() as $file) {
            $hash = explode('_', explode('.', $file)[0], 2)[0];
            $token = $this->sizeTokenOf($file);
            if ($token === null || !isset($tokensByHash[$hash][$token])) {
                $list[] = $file;
            }
        }

        return $list;
    }

    public function deleteObsoleteThumbnails(): int
    {
        $cnt = 0;
        foreach ($this->getObsoleteThumbnails() as $file) {
            if (!$this->thumbnailStorage->fileExists($file)) {
                continue;
            }

            $this->thumbnailStorage->delete($file);
            ++$cnt;
        }

        return $cnt;
    }

    private function exceedsBounds(int $width, int $height): bool
    {
        return ($width * $height) > self::MAX_PIXELS || max($width, $height) > self::MAX_EDGE;
    }

    private function placeholderPng(int $id, ImageType $type): string
    {
        [$width, $height] = $this->placeholderSize($type);
        $hue = ($id * 137) % 360;

        $imagick = new Imagick();
        $imagick->newImage($width, $height, new ImagickPixel(sprintf('hsl(%d, 40%%, 55%%)', $hue)));
        $inner = new Imagick();
        $inner->newImage(max(1, intdiv($width, 2)), max(1, intdiv($height, 2)), new ImagickPixel(sprintf('hsl(%d, 40%%, 72%%)', $hue)));
        $imagick->compositeImage($inner, Imagick::COMPOSITE_OVER, intdiv($width, 4), intdiv($height, 4));
        $imagick->setImageFormat('png');
        $imagick->setImageProperty('comment', sprintf('placeholder %d', $id));

        return $imagick->getImageBlob();
    }

    /**
     * @return array{int, int}
     */
    private function placeholderSize(ImageType $type): array
    {
        $free = ImageTypeDefinitionInterface::FREE_AXIS;
        $best = [self::PLACEHOLDER_FALLBACK_WIDTH, self::PLACEHOLDER_FALLBACK_HEIGHT];
        $bestArea = 0;
        foreach ($this->imageTypeRegistry->getThumbnailSizes($type) as [$width, $height]) {
            $width = $width === $free ? intdiv($height * 4, 3) : $width;
            $height = $height === $free ? intdiv($width * 3, 4) : $height;
            if (($width * $height) > $bestArea) {
                $best = [$width, $height];
                $bestArea = $width * $height;
            }
        }

        return $best;
    }

    private function normaliseMimeType(string $mimeType): string
    {
        $lower = strtolower(trim($mimeType));

        return self::MIME_ALIASES[$lower] ?? $lower;
    }

    public function readOriginal(Image $image): ?string
    {
        try {
            return $this->imageStorage->read($this->sourceKey($image));
        } catch (FilesystemException) {
            return null;
        }
    }

    public function stripOriginalMetadata(Image $image): bool
    {
        $content = $this->readOriginal($image) ?? throw new RuntimeException(sprintf(
            "The original of image '%s' is missing from the storage.",
            $image->getHash(),
        ));
        $stripped = $this->metadataStripper->strip($content);
        if ($stripped === $content) {
            return false;
        }

        $this->imageStorage->write($this->sourceKey($image), $stripped);
        $image->setSize(strlen($stripped));

        return true;
    }

    /**
     * @return array{content: string, mimeType: string}|null null when the original is missing or cannot be rendered
     */
    public function renderPreview(Image $image, int $maxEdge = 1024): ?array
    {
        $source = $this->localCopy($image);
        if ($source === null) {
            return null;
        }

        try {
            $imagick = new Imagick();
            $imagick->readImage($source);
            $imagick->setImageCompressionQuality(90);
            $imagick->autoOrient();
            if ($imagick->getImageWidth() > $maxEdge || $imagick->getImageHeight() > $maxEdge) {
                $imagick->thumbnailImage($maxEdge, $maxEdge, true);
            }
            $imagick->stripImage();
            $imagick->setFormat('webp');

            return ['content' => $imagick->getImageBlob(), 'mimeType' => 'image/webp'];
        } catch (ImagickException $e) {
            $this->logger->error(sprintf("Error rendering preview for image '%s': %s", $image->getHash(), $e->getMessage()));

            return null;
        } finally {
            unlink($source);
        }
    }

    public function renderPng(string $content, int $maxHeight): ?string
    {
        if ($content === '') {
            return null;
        }

        $size = getimagesizefromstring($content);
        if ($size !== false && $this->exceedsBounds($size[0], $size[1])) {
            return null;
        }

        try {
            $probe = new Imagick();
            $probe->pingImageBlob($content);
            if ($this->exceedsBounds($probe->getImageWidth(), $probe->getImageHeight())) {
                return null;
            }
            $probe->clear();

            $imagick = new Imagick();
            $imagick->readImageBlob($content);
            $imagick->autoOrient();
            if ($imagick->getImageHeight() > $maxHeight) {
                $imagick->thumbnailImage(self::FREE_AXIS_CEILING, $maxHeight, true);
            }
            $imagick->stripImage();
            $imagick->setImageFormat('png');

            return $imagick->getImageBlob();
        } catch (ImagickException $e) {
            $this->logger->error(sprintf('Error rendering a PNG: %s', $e->getMessage()));

            return null;
        }
    }

    /**
     * @return array<string, array<string, true>> hash => set of valid size tokens
     */
    private function requiredSizeTokensByHash(): array
    {
        $typesByImageId = $this->imageLocationRepo->findTypesPerImageId();

        $map = [];
        foreach ($this->imageRepo->findAll() as $image) {
            $tokens = [];
            foreach ($this->usedTypes($image, $typesByImageId) as $type) {
                foreach ($this->imageTypeRegistry->getThumbnailSizes($type) as [$width, $height]) {
                    $tokens[$this->thumbnailSizeFormat->format($width, $height)] = true;
                }
            }
            $map[$image->getHash()] = $tokens;
        }

        return $map;
    }

    /**
     * @param iterable<Image> $images
     */
    private function regenerateThumbnailsOf(iterable $images, ?ImageType $only): int
    {
        $typesByImageId = $this->imageLocationRepo->findTypesPerImageId();

        $cnt = 0;
        foreach ($images as $image) {
            foreach ($this->usedTypes($image, $typesByImageId) as $type) {
                if ($only !== null && $type !== $only) {
                    continue;
                }
                $cnt += $this->createThumbnails($image, $type);
            }
        }

        return $cnt;
    }

    /**
     * @param array<int, list<ImageType>> $typesByImageId
     * @return list<ImageType>
     */
    private function usedTypes(Image $image, array $typesByImageId): array
    {
        return [$image->getType(), ...($typesByImageId[(int) $image->getId()] ?? [])];
    }

    private function rotatedQuarterTurn(string $content): string
    {
        $imagick = new Imagick();
        try {
            $imagick->readImageBlob($content);
            $frames = $imagick->getNumberImages();
            for ($index = 0; $index < $frames; ++$index) {
                $imagick->setIteratorIndex($index);
                $imagick->autoOrient();
                $imagick->rotateImage(new ImagickPixel('#00000000'), 90);
                $isLossy = in_array(strtoupper($imagick->getImageFormat()), self::LOSSY_FORMATS, true);
                if ($isLossy && $imagick->getImageCompressionQuality() === 0) {
                    $imagick->setImageCompressionQuality(self::LOSSY_QUALITY);
                }
            }

            return $imagick->getImagesBlob();
        } finally {
            $imagick->clear();
        }
    }

    private function scaleThumbnail(Imagick $imagick, int $width, int $height, ImageFitMode $fitMode, string $target): void
    {
        $free = ImageTypeDefinitionInterface::FREE_AXIS;

        if ($width === $free) {
            $imagick->thumbnailImage(self::FREE_AXIS_CEILING, $height, true);
            $this->logFreeAxisClamp($imagick->getImageWidth(), $imagick->getImageHeight(), $height, $target);

            return;
        }

        if ($height === $free) {
            $imagick->thumbnailImage($width, self::FREE_AXIS_CEILING, true);
            $this->logFreeAxisClamp($imagick->getImageHeight(), $imagick->getImageWidth(), $width, $target);

            return;
        }

        if ($fitMode === ImageFitMode::Fit) {
            $imagick->thumbnailImage($width, $height, true);

            return;
        }

        $imagick->cropThumbnailImage($width, $height);
    }

    private function logFreeAxisClamp(int $freeAxis, int $fixedAxis, int $requestedFixedAxis, string $target): void
    {
        if ($freeAxis !== self::FREE_AXIS_CEILING || $fixedAxis >= $requestedFixedAxis) {
            return;
        }

        $this->logger->warning(sprintf(
            "Thumbnail '%s' hit the %dpx free-axis ceiling; its fixed axis is %dpx instead of the requested %dpx.",
            $target,
            self::FREE_AXIS_CEILING,
            $fixedAxis,
            $requestedFixedAxis,
        ));
    }

    private function detectMimeType(UploadedFile $imageData): string
    {
        $serverMime = $imageData->getMimeType();
        if ($serverMime === null || $serverMime === '') {
            throw new RuntimeException('Could not determine MIME type for uploaded file.');
        }

        $mimeType = $this->normaliseMimeType($serverMime);
        if (!in_array($mimeType, self::ACCEPTED_MIME_TYPES, true)) {
            throw new RuntimeException(sprintf('Refusing upload of unsupported image type "%s".', $mimeType));
        }

        return $mimeType;
    }

    private function detectExtension(UploadedFile $imageData, string $mimeType): string
    {
        $serverExt = $imageData->guessExtension();
        if ($serverExt !== null && $serverExt !== '') {
            return $serverExt;
        }

        $mimeExt = MimeTypes::getDefault()->getExtensions($mimeType)[0] ?? null;
        if ($mimeExt !== null) {
            return $mimeExt;
        }

        $clientExt = $imageData->getClientOriginalExtension();
        if ($clientExt !== '') {
            return strtolower($clientExt);
        }

        throw new RuntimeException('Could not determine file extension for uploaded file.');
    }

    private function sourceKey(Image $image): string
    {
        return $image->getHash() . '.' . $image->getExtension();
    }

    private function thumbnailKey(Image $image, int $width, int $height): string
    {
        return sprintf('%s_%s.webp', $image->getHash(), $this->thumbnailSizeFormat->format($width, $height));
    }

    private function localCopy(Image $image): ?string
    {
        $content = $this->readOriginal($image);
        if ($content === null) {
            $this->logger->error(sprintf("The original of image '%s' is missing from the storage.", $image->getHash()));

            return null;
        }

        $path = sprintf('%s/meetagain-image-%s.%s', sys_get_temp_dir(), bin2hex(random_bytes(8)), $image->getExtension());
        file_put_contents($path, $content);

        return $path;
    }

    /**
     * @return list<string>
     */
    private function thumbnailFiles(): array
    {
        $files = [];
        foreach ($this->thumbnailStorage->listContents('', false) as $item) {
            if ($item instanceof FileAttributes && !str_starts_with(basename($item->path()), '.')) {
                $files[] = $item->path();
            }
        }

        return $files;
    }

    private function sizeTokenOf(string $file): ?string
    {
        return explode('_', explode('.', $file)[0], 2)[1] ?? null;
    }
}
