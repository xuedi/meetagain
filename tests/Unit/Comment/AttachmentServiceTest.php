<?php declare(strict_types=1);

namespace Tests\Unit\Comment;

use App\Comment\AttachmentService;
use App\Comment\Encryption\Key;
use App\Comment\Encryption\KeyProviderInterface;
use App\Comment\Encryption\StreamCipher;
use App\Comment\InvalidContentException;
use App\Entity\Comment;
use App\Entity\CommentAttachment;
use App\Entity\User;
use App\Repository\CommentAttachmentRepository;
use App\Service\Media\ImageService;
use App\Service\Media\MetadataStripper;
use Doctrine\ORM\EntityManagerInterface;
use Imagick;
use ImagickPixel;
use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

class AttachmentServiceTest extends TestCase
{
    private Filesystem $storage;

    /** @var array<string, string> */
    private array $keys = [];

    #[Override]
    protected function setUp(): void
    {
        $this->storage = new Filesystem(new InMemoryFilesystemAdapter());
        $this->keys = [];
    }

    public static function fileProvider(): iterable
    {
        yield 'pdf' => ["%PDF-1.4\n1 0 obj << >> endobj\n%%EOF\n", 'notes.pdf', null];
        yield 'plain text' => ["Kata notes\nline two\n", 'notes.txt', null];
        yield 'html' => ['<!DOCTYPE html><html><body><script>alert(1)</script></body></html>', 'page.html', InvalidContentException::REASON_FILE_TYPE];
        yield 'svg' => [
            '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>',
            'image.svg',
            InvalidContentException::REASON_FILE_TYPE,
        ];
        yield 'executable' => ["\x7FELF\x02\x01\x01" . str_repeat("\0", 60), 'run', InvalidContentException::REASON_FILE_TYPE];
    }

    #[DataProvider('fileProvider')]
    public function testOnlyTheServerDetectedTypeDecides(string $contents, string $clientName, ?string $expectedReason): void
    {
        // Arrange
        $service = $this->makeService();
        $upload = $this->upload($contents, $clientName, 'application/pdf');

        // Act
        $reason = null;
        try {
            $service->validate([$upload], null);
        } catch (InvalidContentException $exception) {
            $reason = $exception->reason;
        }

        // Assert
        self::assertSame($expectedReason, $reason);
    }

    public function testTooManyFilesAreRefused(): void
    {
        // Arrange
        $service = $this->makeService();
        $uploads = array_fill(0, AttachmentService::MAX_FILES, $this->upload("%PDF-1.4\n", 'a.pdf'));

        // Act + Assert
        $this->expectExceptionObject(new InvalidContentException(InvalidContentException::REASON_FILE_COUNT));
        $service->validate($uploads, null, 1);
    }

    public function testUploadsPastTheDailyBudgetAreRefused(): void
    {
        // Arrange
        $text = str_repeat('x', 60);
        $service = $this->makeService(uploadBudget: 100);
        $member = $this->member(7);
        $service->validate([$this->upload($text, 'a.txt')], $member);

        // Act
        $reason = null;
        try {
            $service->validate([$this->upload($text, 'b.txt')], $member);
        } catch (InvalidContentException $exception) {
            $reason = $exception->reason;
        }

        // Assert
        self::assertSame(InvalidContentException::REASON_UPLOAD_BUDGET, $reason);
    }

    public function testTheBudgetIsKeptPerMember(): void
    {
        // Arrange
        $text = str_repeat('x', 60);
        $service = $this->makeService(uploadBudget: 100);
        $service->validate([$this->upload($text, 'a.txt')], $this->member(7));

        // Act
        $service->validate([$this->upload($text, 'b.txt')], $this->member(8));

        // Assert
        $this->addToAssertionCount(1);
    }

    public static function nameProvider(): iterable
    {
        yield 'a path is cut to its base name' => ['../../etc/passwd.txt', 'passwd.txt'];
        yield 'a windows path too' => ['C:\\Users\\me\\Satzung.txt', 'Satzung.txt'];
        yield 'control and markup characters go' => ["Sat\x00zung<b>.txt", 'Satzungb.txt'];
        yield 'nothing left becomes file' => ['..', 'file'];
    }

    #[DataProvider('nameProvider')]
    public function testTheOriginalNameIsCleanedForDisplay(string $clientName, string $expected): void
    {
        // Arrange
        $service = $this->makeService();
        $path = $this->tempFile("plain text\n");

        // Act
        $attachment = $service->store($this->comment(), null, $clientName, $path);

        // Assert
        self::assertSame($expected, $attachment->getOriginalName());
        self::assertStringStartsWith(AttachmentService::DIRECTORY . '/', (string) $attachment->getStorageKey());
    }

    public function testAFileIsStoredEncryptedAndOpensAgain(): void
    {
        // Arrange
        $service = $this->makeService();
        $plain = str_repeat("Protokoll der Vorstandssitzung\n", 4000);

        // Act
        $attachment = $service->store($this->comment(), null, 'protokoll.txt', $this->tempFile($plain));
        $stored = $this->storage->read((string) $attachment->getStorageKey());
        $opened = $service->read($attachment);

        // Assert
        self::assertStringNotContainsString('Protokoll der Vorstandssitzung', $stored);
        self::assertSame($plain, $opened);
        self::assertSame(strlen($plain), $attachment->getSize());
        self::assertSame('text/plain', $attachment->getMimeType());
    }

    public function testATamperedFileOpensAsNothing(): void
    {
        // Arrange
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');
        $service = $this->makeService($logger);
        $attachment = $service->store($this->comment(), null, 'notes.txt', $this->tempFile(str_repeat('x', 1000)));
        $sealed = $this->storage->read((string) $attachment->getStorageKey());
        $sealed[60] = chr(ord($sealed[60]) ^ 1);
        $this->storage->write((string) $attachment->getStorageKey(), $sealed);

        // Act
        $opened = $service->open($attachment);

        // Assert
        self::assertNull($opened);
    }

    public function testAFileWhoseKeyIsGoneOpensAsNothing(): void
    {
        // Arrange
        $service = $this->makeService();
        $attachment = $service->store($this->comment(), null, 'notes.txt', $this->tempFile('secret'));
        $this->keys = [];

        // Act
        $opened = $service->open($attachment);

        // Assert
        self::assertNull($opened);
    }

    public function testAnImageIsStrippedAndGetsBothRenditions(): void
    {
        // Arrange
        $service = $this->makeService();
        $imagick = new Imagick();
        $imagick->newImage(60, 30, new ImagickPixel('red'));
        $imagick->setImageFormat('jpeg');
        $imagick->setImageProfile(
            'xmp',
            '<x:xmpmeta xmlns:x="adobe:ns:meta/"><exif:GPSLatitude xmlns:exif="http://ns.adobe.com/exif/1.0/">53,35N</exif:GPSLatitude></x:xmpmeta>',
        );

        // Act
        $attachment = $service->store($this->comment(), null, 'photo.jpg', $this->tempFile($imagick->getImageBlob()));

        // Assert
        self::assertTrue($attachment->isImage());
        self::assertSame('image/jpeg', $attachment->getMimeType());
        self::assertSame([60, 30], [$attachment->getWidth(), $attachment->getHeight()]);
        $original = new Imagick();
        $original->readImageBlob((string) $service->read($attachment));
        self::assertSame([], $original->getImageProfiles('xmp', false));
        $thumbnail = new Imagick();
        $thumbnail->readImageBlob((string) stream_get_contents(
            $service->open($attachment, AttachmentService::VARIANT_THUMBNAIL) ?? throw new RuntimeException(),
        ));
        self::assertSame([AttachmentService::THUMBNAIL_EDGE, AttachmentService::THUMBNAIL_EDGE], [$thumbnail->getImageWidth(), $thumbnail->getImageHeight()]);
        self::assertSame('WEBP', $thumbnail->getImageFormat());
        self::assertNotNull($service->open($attachment, AttachmentService::VARIANT_DISPLAY));
        self::assertGreaterThan(0, $attachment->getRenditionSize());
    }

    public static function inlineProvider(): iterable
    {
        yield 'pdf opens in the browser' => ['application/pdf', false, true];
        yield 'plain text opens in the browser' => ['text/plain', false, true];
        yield 'an image opens in the browser' => ['image/png', true, true];
        yield 'docx downloads' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', false, false];
        yield 'epub downloads' => ['application/epub+zip', false, false];
    }

    #[DataProvider('inlineProvider')]
    public function testOnlyPdfTextAndImagesOpenInline(string $mimeType, bool $isImage, bool $expected): void
    {
        // Arrange
        $service = $this->makeService();
        $attachment = new CommentAttachment();
        $attachment->setMimeType($mimeType);
        if ($isImage) {
            $attachment->setThumbnailKey('a');
            $attachment->setDisplayKey('b');
        }

        // Act
        $inline = $service->isInline($attachment);

        // Assert
        self::assertSame($expected, $inline);
    }

    public function testRemovingAFileDeletesEveryStoredKey(): void
    {
        // Arrange
        $service = $this->makeService();
        $imagick = new Imagick();
        $imagick->newImage(20, 20, new ImagickPixel('blue'));
        $imagick->setImageFormat('png');
        $attachment = $service->store($this->comment(), null, 'dot.png', $this->tempFile($imagick->getImageBlob()));

        // Act
        $service->removeFiles($attachment);

        // Assert
        foreach ($attachment->storedKeys() as $storageKey) {
            self::assertFalse($this->storage->fileExists($storageKey));
        }
        self::assertCount(3, $attachment->storedKeys());
    }

    private function member(int $id): User
    {
        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn($id);

        return $user;
    }

    private function makeService(?LoggerInterface $logger = null, int $uploadBudget = 1_000_000): AttachmentService
    {
        $imageService = $this->createStub(ImageService::class);
        $imageService->method('exceedsPixelBound')->willReturn(false);

        return new AttachmentService(
            $this->createStub(CommentAttachmentRepository::class),
            $this->createStub(EntityManagerInterface::class),
            $this->storage,
            new StreamCipher(),
            $imageService,
            new MetadataStripper(),
            $logger ?? $this->createStub(LoggerInterface::class),
            [$this->keyProvider()],
            new RateLimiterFactory([
                'id' => 'comment_upload',
                'policy' => 'sliding_window',
                'limit' => $uploadBudget,
                'interval' => '1 day',
            ], new InMemoryStorage()),
        );
    }

    private function keyProvider(): KeyProviderInterface
    {
        $keys = &$this->keys;

        return new class($keys) implements KeyProviderInterface {
            /**
             * @param array<string, string> $keys
             */
            public function __construct(
                private array &$keys,
            ) {}

            #[Override]
            public function keyForTarget(string $targetType, int $targetId): Key
            {
                $id = sprintf('%s-%d', $targetType, $targetId);
                $this->keys[$id] ??= random_bytes(StreamCipher::KEY_BYTES);

                return new Key($id, $this->keys[$id]);
            }

            #[Override]
            public function keyById(string $keyId): ?Key
            {
                return isset($this->keys[$keyId]) ? new Key($keyId, $this->keys[$keyId]) : null;
            }
        };
    }

    private function comment(): Comment
    {
        $comment = new Comment();
        $comment->setTargetType('topic');
        $comment->setTargetId(7);

        return $comment;
    }

    private function upload(string $contents, string $clientName, ?string $clientMime = null): UploadedFile
    {
        return new UploadedFile($this->tempFile($contents), $clientName, $clientMime, null, true);
    }

    private function tempFile(string $contents): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'attachment');
        file_put_contents($path, $contents);

        return $path;
    }
}
