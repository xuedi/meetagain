<?php declare(strict_types=1);

namespace Tests\Unit\Portability;

use App\Entity\Image;
use App\Entity\User;
use App\Enum\ImageType;
use App\Portability\ImageImporter;
use App\Portability\ImportContext;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ImportContextTest extends TestCase
{
    private string $archiveDir = '';

    protected function setUp(): void
    {
        $this->archiveDir = sys_get_temp_dir() . '/import-context-' . uniqid('', true);
        mkdir($this->archiveDir . '/images', 0o777, true);
        mkdir($this->archiveDir . '/files', 0o777, true);
        file_put_contents($this->archiveDir . '/images/a.jpg', 'pretend-jpeg');
        file_put_contents($this->archiveDir . '/files/voucher.pdf', '%PDF-1.4 pretend');
    }

    protected function tearDown(): void
    {
        foreach (['/images/a.jpg', '/images', '/files/voucher.pdf', '/files', ''] as $suffix) {
            $path = $this->archiveDir . $suffix;
            if (is_dir($path)) {
                rmdir($path);
                continue;
            }
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function testAnImageCreditedOnlyToTheImportAccountTakesTheUploaderARowNames(): void
    {
        // Arrange
        $systemUser = new User();
        $member = new User();
        $image = new Image()->setUploader($systemUser);

        // Act
        $imported = $this->context($systemUser, $image)->importImage('images/a.jpg', ImageType::PluginDishesPreview, $member);

        // Assert
        static::assertSame($member, $imported?->getUploader());
    }

    public function testTheSameArchivePathTwiceInOneImportGivesOneImage(): void
    {
        // Arrange
        $systemUser = new User();
        $image = new Image()->setUploader($systemUser);
        $imageImporter = $this->createMock(ImageImporter::class);
        $imageImporter->expects($this->once())->method('import')->willReturn($image);
        $context = $this->subject($imageImporter, $systemUser);

        // Act
        $first = $context->importImage('images/a.jpg', ImageType::EventTeaser);
        $second = $context->importImage('images/a.jpg', ImageType::EventTeaser);

        // Assert
        static::assertSame($image, $first);
        static::assertSame($image, $second);
    }

    public function testAnImageTheCleanImportReleasedComesBackForItsArchivedName(): void
    {
        // Arrange
        $systemUser = new User();
        $released = new Image()->setUploader($systemUser);
        $imageImporter = $this->createMock(ImageImporter::class);
        $imageImporter->method('archivedName')->willReturn((string) $released->getHash());
        $imageImporter->expects($this->never())->method('import');
        $context = new ImportContext($imageImporter, $this->archiveDir, $systemUser, releasedImages: [(string) $released->getHash() => $released]);

        // Act
        $imported = $context->importImage('images/a.jpg', ImageType::EventTeaser);

        // Assert
        static::assertSame($released, $imported);
    }

    public function testAnImageWithARealUploaderKeepsIt(): void
    {
        // Arrange
        $systemUser = new User();
        $owner = new User();
        $image = new Image()->setUploader($owner);

        // Act
        $imported = $this->context($systemUser, $image)->importImage('images/a.jpg', ImageType::PluginDishesPreview, new User());

        // Assert
        static::assertSame($owner, $imported?->getUploader());
    }

    public function testWithoutANamedUploaderTheImportAccountIsCredited(): void
    {
        // Arrange
        $systemUser = new User();
        $imageImporter = $this->createMock(ImageImporter::class);
        $imageImporter
            ->expects($this->once())
            ->method('import')
            ->with($this->archiveDir . '/images/a.jpg', ImageType::EventTeaser, $systemUser)
            ->willReturn(null);

        // Act
        $this->subject($imageImporter, $systemUser)->importImage('images/a.jpg', ImageType::EventTeaser);
    }

    public function testAStoredImageIsNeverCreditedToAMatchedMember(): void
    {
        // Arrange
        $systemUser = new User();
        $member = new User();
        $image = new Image()->setUploader($systemUser);
        $context = $this->context($systemUser, $image);
        $context->mapUser('ada@example.org', $member, false);

        // Act
        $imported = $context->importImage('images/a.jpg', ImageType::PluginDishesPreview, $member);

        // Assert
        static::assertSame($systemUser, $imported?->getUploader());
    }

    public function testANewImageNamingAMatchedMemberIsCreditedToTheImportAccount(): void
    {
        // Arrange
        $systemUser = new User();
        $member = new User();
        $imageImporter = $this->createMock(ImageImporter::class);
        $imageImporter
            ->expects($this->once())
            ->method('import')
            ->with($this->archiveDir . '/images/a.jpg', ImageType::EventTeaser, $systemUser)
            ->willReturn(null);
        $context = $this->subject($imageImporter, $systemUser);
        $context->mapUser('ada@example.org', $member, false);

        // Act
        $context->importImage('images/a.jpg', ImageType::EventTeaser, $member);
    }

    public function testOnlyACreatedMemberResolvesAsCreated(): void
    {
        // Arrange
        $created = new User();
        $matched = new User();
        $context = $this->context(new User(), new Image());
        $context->mapUser('new@example.org', $created, true);
        $context->mapUser('old@example.org', $matched, false);

        // Act
        $resolved = [$context->resolveCreatedUser('new@example.org'), $context->resolveCreatedUser('old@example.org')];

        // Assert
        static::assertSame([$created, null], $resolved);
        static::assertFalse($context->namesMatchedUser('new@example.org'));
        static::assertTrue($context->namesMatchedUser('old@example.org'));
        static::assertFalse($context->namesMatchedUser(null));
        static::assertSame($matched, $context->resolveRef(User::class, 'old@example.org'));
    }

    #[DataProvider('traversingPathProvider')]
    public function testAPathPointingOutsideTheArchiveAbortsTheImport(string $path): void
    {
        // Arrange
        $imageImporter = $this->createMock(ImageImporter::class);
        $imageImporter->expects($this->never())->method('import');

        // Assert
        $this->expectException(RuntimeException::class);

        // Act
        $this->subject($imageImporter, new User())->importImage($path, ImageType::EventTeaser);
    }

    public static function traversingPathProvider(): iterable
    {
        yield 'climbing out of the extraction directory' => ['../../../../etc/passwd'];
        yield 'climbing out and back in' => ['images/../../secrets/.env.local.php'];
        yield 'an absolute path' => ['/etc/passwd'];
        yield 'a null byte truncating the extension' => ["images/a.jpg\0.php"];
    }

    public function testAPathTheArchiveSimplyDoesNotCarryIsStillHandedOn(): void
    {
        // Arrange
        $imageImporter = $this->createMock(ImageImporter::class);
        $imageImporter
            ->expects($this->once())
            ->method('import')
            ->with($this->archiveDir . '/images/gone.jpg')
            ->willReturn(null);

        // Act
        $imported = $this->subject($imageImporter, new User())->importImage('images/gone.jpg', ImageType::EventTeaser);

        // Assert
        static::assertNull($imported);
    }

    public function testASymlinkLeadingOutOfTheArchiveAbortsTheImport(): void
    {
        // Arrange
        symlink('/etc/passwd', $this->archiveDir . '/images/escape.jpg');

        $imageImporter = $this->createMock(ImageImporter::class);
        $imageImporter->expects($this->never())->method('import');

        // Assert
        $this->expectException(RuntimeException::class);

        try {
            // Act
            $this->subject($imageImporter, new User())->importImage('images/escape.jpg', ImageType::EventTeaser);
        } finally {
            unlink($this->archiveDir . '/images/escape.jpg');
        }
    }

    private function context(User $systemUser, Image $image): ImportContext
    {
        $imageImporter = $this->createStub(ImageImporter::class);
        $imageImporter->method('import')->willReturn($image);

        return $this->subject($imageImporter, $systemUser);
    }

    public function testAnArchivedFileIsReadFromTheFilesFolderOnlyAndWithinItsSize(): void
    {
        // Arrange
        $context = $this->subject($this->createStub(ImageImporter::class), new User());

        // Act
        $read = $context->archivedFile('files/voucher.pdf', 1024);
        $tooLarge = $context->archivedFile('files/voucher.pdf', 4);
        $image = $context->archivedFile('images/a.jpg', 1024);
        $missing = $context->archivedFile('files/gone.pdf', 1024);

        // Assert
        static::assertSame(['%PDF-1.4 pretend', null, null, null], [$read, $tooLarge, $image, $missing]);
    }

    public function testAnArchivedFilePathClimbingOutAbortsTheImport(): void
    {
        // Arrange
        $context = $this->subject($this->createStub(ImageImporter::class), new User());

        // Assert
        $this->expectException(RuntimeException::class);

        // Act
        $context->archivedFile('files/../../secrets.pdf', 1024);
    }

    private function subject(ImageImporter $imageImporter, User $systemUser): ImportContext
    {
        return new ImportContext($imageImporter, $this->archiveDir, $systemUser);
    }
}
