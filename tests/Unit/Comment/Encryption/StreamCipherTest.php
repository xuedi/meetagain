<?php declare(strict_types=1);

namespace Tests\Unit\Comment\Encryption;

use App\Comment\Encryption\StreamCipher;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

class StreamCipherTest extends TestCase
{
    public static function sizeProvider(): iterable
    {
        yield 'empty file' => [0];
        yield 'one byte' => [1];
        yield 'exactly one chunk' => [StreamCipher::CHUNK_BYTES];
        yield 'one chunk and a byte' => [StreamCipher::CHUNK_BYTES + 1];
        yield 'several chunks' => [(StreamCipher::CHUNK_BYTES * 3) + 17];
    }

    #[DataProvider('sizeProvider')]
    public function testARoundTripReturnsTheSameBytes(int $size): void
    {
        // Arrange
        $cipher = new StreamCipher();
        $key = random_bytes(StreamCipher::KEY_BYTES);
        $plain = $size > 0 ? random_bytes($size) : '';

        // Act
        $sealed = $cipher->encryptString($plain, $key);
        $opened = $cipher->decryptString($sealed, $key);

        // Assert
        self::assertSame($plain, $opened);
    }

    public function testTheStoredBytesNeverContainThePlaintext(): void
    {
        // Arrange
        $cipher = new StreamCipher();
        $plain = str_repeat('Satzung des Judo-Club Möwe Hamburg. ', 5000);

        // Act
        $sealed = $cipher->encryptString($plain, random_bytes(StreamCipher::KEY_BYTES));

        // Assert
        self::assertStringNotContainsString('Satzung des Judo-Club', $sealed);
    }

    public static function damageProvider(): iterable
    {
        yield 'a flipped byte in a middle chunk' => [static function (string $sealed): string {
            $sealed[StreamCipher::CHUNK_BYTES + 100] = chr(ord($sealed[StreamCipher::CHUNK_BYTES + 100]) ^ 1);

            return $sealed;
        }];
        yield 'the final chunk cut off' => [static fn(string $sealed): string => substr($sealed, 0, -40)];
        yield 'a whole chunk dropped' => [static fn(string $sealed): string => substr($sealed, 0, 24 + StreamCipher::CHUNK_BYTES + 17)];
        yield 'bytes after the final chunk' => [static fn(string $sealed): string => $sealed . 'trailing'];
        yield 'no header' => [static fn(string $sealed): string => substr($sealed, 0, 10)];
    }

    #[DataProvider('damageProvider')]
    public function testADamagedFileIsRefused(callable $damage): void
    {
        // Arrange
        $cipher = new StreamCipher();
        $key = random_bytes(StreamCipher::KEY_BYTES);
        $sealed = $damage($cipher->encryptString(random_bytes((StreamCipher::CHUNK_BYTES * 2) + 5), $key));

        // Act + Assert
        $this->expectException(UnexpectedValueException::class);
        $cipher->decryptString($sealed, $key);
    }

    public function testAnotherKeyCannotOpenTheFile(): void
    {
        // Arrange
        $cipher = new StreamCipher();
        $sealed = $cipher->encryptString('manuscript', random_bytes(StreamCipher::KEY_BYTES));

        // Act + Assert
        $this->expectException(UnexpectedValueException::class);
        $cipher->decryptString($sealed, random_bytes(StreamCipher::KEY_BYTES));
    }
}
