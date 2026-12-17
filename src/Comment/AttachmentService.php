<?php declare(strict_types=1);

namespace App\Comment;

use App\Comment\Encryption\Key;
use App\Comment\Encryption\KeyProviderInterface;
use App\Comment\Encryption\StreamCipher;
use App\Entity\Comment;
use App\Entity\CommentAttachment;
use App\Entity\User;
use App\Repository\CommentAttachmentRepository;
use App\Service\Media\ImageService;
use App\Service\Media\MetadataStripper;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Imagick;
use ImagickException;
use ImagickPixel;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use LogicException;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Mime\MimeTypes;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Throwable;
use UnexpectedValueException;

readonly class AttachmentService
{
    public const int MAX_FILE_BYTES = 16 * 1024 * 1024;
    public const int MAX_FILES = 8;
    public const int THUMBNAIL_EDGE = 400;
    public const int DISPLAY_EDGE = 1600;
    public const string DIRECTORY = 'attachments';

    public const array IMAGE_MIME_TYPES = [
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/webp',
        'image/avif',
        'image/heic',
        'image/heif',
    ];

    public const array DOCUMENT_MIME_TYPES = [
        'application/pdf',
        'text/plain',
        'text/markdown',
        'text/x-markdown',
        'application/vnd.oasis.opendocument.text',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/epub+zip',
    ];

    public const array INLINE_MIME_TYPES = ['application/pdf', 'text/plain'];

    public const string VARIANT_ORIGINAL = 'original';
    public const string VARIANT_THUMBNAIL = 'thumbnail';
    public const string VARIANT_DISPLAY = 'display';
    public const string RENDITION_MIME_TYPE = 'image/webp';

    private const int RENDITION_QUALITY = 85;

    /**
     * @param iterable<KeyProviderInterface> $keyProviders
     */
    public function __construct(
        private CommentAttachmentRepository $repository,
        private EntityManagerInterface $em,
        #[Target('privateStorage')]
        private FilesystemOperator $privateStorage,
        private StreamCipher $cipher,
        private ImageService $imageService,
        private MetadataStripper $metadataStripper,
        private LoggerInterface $logger,
        #[AutowireIterator(KeyProviderInterface::class)]
        private iterable $keyProviders,
        #[Target('comment_upload')]
        private RateLimiterFactoryInterface $commentUploadLimiter,
    ) {}

    public function find(int $id): ?CommentAttachment
    {
        return $this->repository->find($id);
    }

    /**
     * @param list<UploadedFile> $files
     * @throws InvalidContentException
     */
    public function validate(array $files, ?User $uploader, int $alreadyAttached = 0): void
    {
        if (($alreadyAttached + count($files)) > self::MAX_FILES) {
            throw new InvalidContentException(InvalidContentException::REASON_FILE_COUNT);
        }

        $bytes = 0;
        foreach ($files as $file) {
            if (!$file->isValid() || (int) $file->getSize() > self::MAX_FILE_BYTES) {
                throw new InvalidContentException(InvalidContentException::REASON_FILE_SIZE);
            }
            if ($this->detectMimeType($file->getPathname()) === null) {
                throw new InvalidContentException(InvalidContentException::REASON_FILE_TYPE);
            }
            $bytes += (int) $file->getSize();
        }

        $limiterKey = sprintf('user-%d', (int) $uploader?->getId());
        if ($bytes > 0 && !$this->commentUploadLimiter->create($limiterKey)->consume($bytes)->isAccepted()) {
            throw new InvalidContentException(InvalidContentException::REASON_UPLOAD_BUDGET);
        }
    }

    /**
     * @param list<UploadedFile> $files
     * @throws InvalidContentException
     */
    public function attach(Comment $comment, ?User $uploader, array $files, int $firstPosition = 0): void
    {
        $stored = [];
        try {
            foreach ($files as $file) {
                $stored[] = $this->store($comment, $uploader, $file->getClientOriginalName(), $file->getPathname());
            }
        } catch (Throwable $exception) {
            foreach ($stored as $attachment) {
                $this->removeFiles($attachment);
            }

            throw $exception;
        }

        $position = $firstPosition;
        foreach ($stored as $attachment) {
            $attachment->setPosition($position);
            $comment->addAttachment($attachment);
            $this->em->persist($attachment);
            $position++;
        }
    }

    /**
     * @throws InvalidContentException
     */
    public function store(Comment $comment, ?User $uploader, string $originalName, string $path): CommentAttachment
    {
        $mimeType = $this->detectMimeType($path);
        if ($mimeType === null) {
            throw new InvalidContentException(InvalidContentException::REASON_FILE_TYPE);
        }

        $key = $this->keyForTarget((string) $comment->getTargetType(), (int) $comment->getTargetId());
        $attachment = new CommentAttachment();
        $attachment->setComment($comment);
        $attachment->setUploader($uploader);
        $attachment->setOriginalName($this->cleanName($originalName));
        $attachment->setMimeType($mimeType);
        $attachment->setKeyId($key->id);
        $attachment->setCreatedAt(new DateTimeImmutable());

        if (in_array($mimeType, self::IMAGE_MIME_TYPES, true)) {
            $this->storeImage($attachment, $path, $key);

            return $attachment;
        }

        $size = filesize($path);
        $source = fopen($path, 'rb');
        if ($size === false || $source === false) {
            throw new RuntimeException('The uploaded file could not be read.');
        }
        $attachment->setSize($size);
        try {
            $attachment->setStorageKey($this->write($source, $key));
        } finally {
            fclose($source);
        }

        return $attachment;
    }

    /**
     * @return resource|null the plain bytes, rewound, or null when the file is gone or fails authentication
     */
    public function open(CommentAttachment $attachment, string $variant = self::VARIANT_ORIGINAL)
    {
        $storageKey = match ($variant) {
            self::VARIANT_THUMBNAIL => $attachment->getThumbnailKey(),
            self::VARIANT_DISPLAY => $attachment->getDisplayKey(),
            default => $attachment->getStorageKey(),
        };
        if ($storageKey === null) {
            return null;
        }

        $key = $this->keyById($attachment->getKeyId());
        if ($key === null) {
            $this->logger->error('A comment attachment has no encryption key.', ['attachment_id' => $attachment->getId(), 'key_id' => $attachment->getKeyId()]);

            return null;
        }

        try {
            return $this->cipher->decrypt($this->privateStorage->readStream($storageKey), $key->bytes);
        } catch (FilesystemException $exception) {
            $this->logger->error('A comment attachment file is missing from storage.', ['attachment_id' => $attachment->getId(), 'exception' => $exception]);
        } catch (UnexpectedValueException $exception) {
            $this->logger->error('A comment attachment failed authentication.', ['attachment_id' => $attachment->getId(), 'exception' => $exception]);
        }

        return null;
    }

    public function read(CommentAttachment $attachment): ?string
    {
        $stream = $this->open($attachment);

        return $stream === null ? null : (string) stream_get_contents($stream);
    }

    public function removeFiles(CommentAttachment $attachment): void
    {
        $this->deleteKeys($attachment->storedKeys());
    }

    public function removeFilesForTarget(string $targetType, int $targetId): void
    {
        foreach ($this->repository->findForTarget($targetType, $targetId) as $attachment) {
            $this->removeFiles($attachment);
        }
    }

    public function forgetUploadsOf(User $uploader): int
    {
        $attachments = $this->repository->findUploadedBy($uploader);
        foreach ($attachments as $attachment) {
            $this->removeFiles($attachment);
            $attachment->setStorageKey(null);
            $attachment->setThumbnailKey(null);
            $attachment->setDisplayKey(null);
            $attachment->setRenditionSize(0);
        }
        $this->em->flush();

        return count($attachments);
    }

    public function replaceWithPlaceholder(CommentAttachment $attachment): void
    {
        if ($attachment->isRemoved()) {
            return;
        }

        $comment = $attachment->getComment();
        $key = $this->keyForTarget((string) $comment?->getTargetType(), (int) $comment?->getTargetId());
        $this->removeFiles($attachment);
        $attachment->setKeyId($key->id);

        if ($attachment->isImage()) {
            $placeholder = $this->placeholderImage(
                (int) $attachment->getId(),
                $attachment->getWidth() ?? self::DISPLAY_EDGE,
                $attachment->getHeight() ?? self::DISPLAY_EDGE,
            );
            $attachment->setMimeType('image/png');
            $attachment->setOriginalName(sprintf('image-%d.png', (int) $attachment->getId()));
            $this->storeImageBlob($attachment, $placeholder, $key);

            return;
        }

        $placeholder = sprintf("placeholder %d\n", (int) $attachment->getId());
        $attachment->setMimeType('text/plain');
        $attachment->setOriginalName(sprintf('file-%d.txt', (int) $attachment->getId()));
        $attachment->setSize(strlen($placeholder));
        $attachment->setStorageKey($this->writeString($placeholder, $key));
    }

    public function isInline(CommentAttachment $attachment): bool
    {
        return $attachment->isImage() || in_array($attachment->getMimeType(), self::INLINE_MIME_TYPES, true);
    }

    public function detectMimeType(string $path): ?string
    {
        $detected = MimeTypes::getDefault()->guessMimeType($path);
        if ($detected === null) {
            return null;
        }

        $lower = strtolower($detected);
        $mimeType = ImageService::MIME_ALIASES[$lower] ?? $lower;
        $isAccepted = in_array($mimeType, self::IMAGE_MIME_TYPES, true) || in_array($mimeType, self::DOCUMENT_MIME_TYPES, true);

        return $isAccepted ? $mimeType : null;
    }

    private function storeImage(CommentAttachment $attachment, string $path, Key $key): void
    {
        if ($this->imageService->exceedsPixelBound($path)) {
            throw new InvalidContentException(InvalidContentException::REASON_FILE_SIZE);
        }

        try {
            $stripped = $this->metadataStripper->strip((string) file_get_contents($path));
        } catch (RuntimeException) {
            throw new InvalidContentException(InvalidContentException::REASON_FILE_TYPE);
        }

        $this->storeImageBlob($attachment, $stripped, $key);
    }

    private function storeImageBlob(CommentAttachment $attachment, string $content, Key $key): void
    {
        $written = [];
        try {
            [$width, $height, $thumbnail, $display] = $this->renditions($content);
            $written[] = $this->writeString($content, $key);
            $written[] = $this->writeString($thumbnail, $key);
            $written[] = $this->writeString($display, $key);
            [$originalKey, $thumbnailKey, $displayKey] = $written;

            $attachment->setSize(strlen($content));
            $attachment->setDimensions($width, $height);
            $attachment->setStorageKey($originalKey);
            $attachment->setThumbnailKey($thumbnailKey);
            $attachment->setDisplayKey($displayKey);
            $attachment->setRenditionSize(strlen($thumbnail) + strlen($display));
        } catch (Throwable $exception) {
            $this->deleteKeys($written);

            throw $exception;
        }
    }

    /**
     * @return array{int, int, string, string} width, height, thumbnail and display rendition
     */
    private function renditions(string $content): array
    {
        try {
            $imagick = new Imagick();
            $imagick->readImageBlob($content);
            $imagick->setIteratorIndex(0);
            $imagick->autoOrient();
            $width = $imagick->getImageWidth();
            $height = $imagick->getImageHeight();

            $display = clone $imagick;
            if ($width > self::DISPLAY_EDGE || $height > self::DISPLAY_EDGE) {
                $display->thumbnailImage(self::DISPLAY_EDGE, self::DISPLAY_EDGE, true);
            }

            $thumbnail = clone $imagick;
            $thumbnail->cropThumbnailImage(self::THUMBNAIL_EDGE, self::THUMBNAIL_EDGE);

            $renditions = [$width, $height, $this->webp($thumbnail), $this->webp($display)];
            $imagick->clear();

            return $renditions;
        } catch (ImagickException) {
            throw new InvalidContentException(InvalidContentException::REASON_FILE_TYPE);
        }
    }

    private function webp(Imagick $imagick): string
    {
        $imagick->stripImage();
        $imagick->setImageFormat('webp');
        $imagick->setImageCompressionQuality(self::RENDITION_QUALITY);
        $blob = $imagick->getImageBlob();
        $imagick->clear();

        return $blob;
    }

    private function placeholderImage(int $id, int $width, int $height): string
    {
        $scale = min(1.0, self::DISPLAY_EDGE / max($width, $height, 1));
        $hue = ($id * 137) % 360;
        $colour = new ImagickPixel(sprintf('hsl(%d, 40%%, 60%%)', $hue));
        $imagick = new Imagick();
        $imagick->newImage(max(1, (int) ($width * $scale)), max(1, (int) ($height * $scale)), $colour);
        $imagick->setImageFormat('png');
        $blob = $imagick->getImageBlob();
        $imagick->clear();

        return $blob;
    }

    /**
     * @param resource $plain
     */
    private function write($plain, Key $key): string
    {
        $storageKey = sprintf('%s/%s', self::DIRECTORY, bin2hex(random_bytes(16)));
        $this->privateStorage->writeStream($storageKey, $this->cipher->encrypt($plain, $key->bytes));

        return $storageKey;
    }

    private function writeString(string $plain, Key $key): string
    {
        $source = fopen('php://temp', 'w+b');
        if ($source === false) {
            throw new RuntimeException('A temporary stream could not be opened.');
        }
        fwrite($source, $plain);
        rewind($source);

        return $this->write($source, $key);
    }

    /**
     * @param list<string> $storageKeys
     */
    private function deleteKeys(array $storageKeys): void
    {
        foreach ($storageKeys as $storageKey) {
            try {
                $this->privateStorage->delete($storageKey);
            } catch (FilesystemException $exception) {
                $this->logger->warning('A comment attachment file could not be deleted.', ['storage_key' => $storageKey, 'exception' => $exception]);
            }
        }
    }

    private function cleanName(string $name): string
    {
        $base = basename(str_replace('\\', '/', $name));
        $printable = (string) preg_replace('/[\x00-\x1F\x7F<>:"\/\\\\|?*]/u', '', $base);
        $clean = trim((string) preg_replace('/\s+/u', ' ', $printable));
        if ($clean === '' || $clean === '.' || $clean === '..') {
            return 'file';
        }

        return mb_substr($clean, 0, CommentAttachment::MAX_NAME_LENGTH);
    }

    private function keyForTarget(string $targetType, int $targetId): Key
    {
        foreach ($this->keyProviders as $provider) {
            $key = $provider->keyForTarget($targetType, $targetId);
            if ($key !== null) {
                return $key;
            }
        }

        throw new LogicException('No attachment key provider answered.');
    }

    private function keyById(string $keyId): ?Key
    {
        foreach ($this->keyProviders as $provider) {
            $key = $provider->keyById($keyId);
            if ($key !== null) {
                return $key;
            }
        }

        return null;
    }
}
