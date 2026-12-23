<?php declare(strict_types=1);

namespace Tests\Unit\Service\System;

use App\ExtendedFilesystem;
use App\Service\System\LogService;
use PHPUnit\Framework\TestCase;

class LogServiceTest extends TestCase
{
    private const string LOGS_DIR = '/var/log';
    private const string ENV = 'prod';

    public function testGetAllEntriesReturnsEmptyWhenLogFileMissing(): void
    {
        // Arrange
        $fs = $this->createStub(ExtendedFilesystem::class);
        $fs->method('isFile')->willReturn(false);
        $service = new LogService($fs, self::LOGS_DIR, self::ENV);

        // Act
        $entries = $service->getAllEntries();

        // Assert
        static::assertSame([], $entries);
    }

    public function testGetAllEntriesReturnsParsedLinesInFileOrder(): void
    {
        // Arrange
        $fs = $this->createStub(ExtendedFilesystem::class);
        $fs->method('isFile')->willReturn(true);
        $fs->method('getFileContents')->willReturn(implode("\n", [
            '[2026-05-12T10:00:00+00:00] app.INFO: first',
            '[2026-05-12T10:00:01+00:00] app.WARNING: second',
            '[2026-05-12T10:00:02+00:00] app.ERROR: third',
            '',
        ]));
        $service = new LogService($fs, self::LOGS_DIR, self::ENV);

        // Act
        $entries = $service->getAllEntries();

        // Assert
        static::assertCount(3, $entries);
        static::assertSame('first', $entries[0]->getMessage());
        static::assertSame('second', $entries[1]->getMessage());
        static::assertSame('third', $entries[2]->getMessage());
    }

    public function testFilterEntriesHonoursLevelFilter(): void
    {
        // Arrange
        $fs = $this->createStub(ExtendedFilesystem::class);
        $fs->method('isFile')->willReturn(true);
        $fs->method('getFileContents')->willReturn(implode("\n", [
            '[2026-05-12T10:00:00+00:00] app.INFO: keep me out',
            '[2026-05-12T10:00:01+00:00] app.ERROR: keep me in',
        ]));
        $service = new LogService($fs, self::LOGS_DIR, self::ENV);

        // Act
        $entries = $service->filterEntries($service->getAllEntries(), null, ['ERROR']);

        // Assert
        static::assertCount(1, $entries);
        static::assertSame('keep me in', $entries[0]->getMessage());
    }

    public function testClearDeletesTheLogFile(): void
    {
        // Arrange
        $deleted = [];
        $fs = $this->createStub(ExtendedFilesystem::class);
        $fs->method('isFile')->willReturn(true);
        $fs->method('deleteFile')->willReturnCallback(static function (string $path) use (&$deleted): bool {
            $deleted[] = $path;
            return true;
        });
        $service = new LogService($fs, self::LOGS_DIR, self::ENV);

        // Act
        $count = $service->clear();

        // Assert
        static::assertSame(1, $count);
        static::assertSame(['/var/log/prod.log'], $deleted);
    }

    public function testClearOnlyCountsFilesItActuallyRemoved(): void
    {
        // Arrange
        $fs = $this->createStub(ExtendedFilesystem::class);
        $fs->method('isFile')->willReturn(true);
        $fs->method('deleteFile')->willReturn(false);
        $service = new LogService($fs, self::LOGS_DIR, self::ENV);

        // Act
        $count = $service->clear();

        // Assert
        static::assertSame(0, $count);
    }

    public function testFindByHashReturnsMatchingEntry(): void
    {
        // Arrange
        $line = '[2026-05-12T10:00:00+00:00] app.ERROR: trackable {"k":"v"}';
        $fs = $this->createStub(ExtendedFilesystem::class);
        $fs->method('isFile')->willReturn(true);
        $fs->method('getFileContents')->willReturn($line);
        $service = new LogService($fs, self::LOGS_DIR, self::ENV);

        // Act
        $expectedHash = $service->getAllEntries()[0]->getHash();
        $found = $service->findByHash($expectedHash);

        // Assert
        static::assertNotNull($found);
        static::assertSame('trackable', $found->getMessage());
    }

    public function testFindByHashReturnsNullForUnknownHash(): void
    {
        // Arrange
        $fs = $this->createStub(ExtendedFilesystem::class);
        $fs->method('isFile')->willReturn(true);
        $fs->method('getFileContents')->willReturn('[2026-05-12T10:00:00+00:00] app.INFO: msg');
        $service = new LogService($fs, self::LOGS_DIR, self::ENV);

        // Act
        $found = $service->findByHash('0000000000000000');

        // Assert
        static::assertNull($found);
    }

    public function testGetTotalSizeIsTheLogFileSize(): void
    {
        // Arrange
        $fs = $this->createStub(ExtendedFilesystem::class);
        $fs->method('isFile')->willReturn(true);
        $fs->method('getFileSize')->willReturn(1200);
        $service = new LogService($fs, self::LOGS_DIR, self::ENV);

        // Act / Assert
        static::assertSame(1200, $service->getTotalSize());
    }

    public function testGetTotalSizeIgnoresAnUnreadableFile(): void
    {
        // Arrange
        $fs = $this->createStub(ExtendedFilesystem::class);
        $fs->method('isFile')->willReturn(true);
        $fs->method('getFileSize')->willReturn(false);
        $service = new LogService($fs, self::LOGS_DIR, self::ENV);

        // Act / Assert
        static::assertSame(0, $service->getTotalSize());
    }
}
