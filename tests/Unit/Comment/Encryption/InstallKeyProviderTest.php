<?php declare(strict_types=1);

namespace Tests\Unit\Comment\Encryption;

use App\Comment\Encryption\InstallKeyProvider;
use App\Comment\Encryption\StreamCipher;
use App\Service\AppStateService;
use App\Service\Security\SecretBox;
use PHPUnit\Framework\TestCase;

class InstallKeyProviderTest extends TestCase
{
    public function testTheFirstUseGeneratesOneKeyAndStoresItSealed(): void
    {
        // Arrange
        $stored = null;
        $appState = $this->createStub(AppStateService::class);
        $appState
            ->method('get')
            ->willReturnCallback(static function () use (&$stored): ?string {
                return $stored;
            });
        $appState
            ->method('setIfAbsent')
            ->willReturnCallback(static function (string $key, string $value) use (&$stored): string {
                $stored ??= $value;

                return $stored;
            });
        $secretBox = new SecretBox(base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES)));
        $provider = new InstallKeyProvider($appState, $secretBox);

        // Act
        $first = $provider->keyForTarget('topic', 1);
        $second = $provider->keyForTarget('event', 2);
        $byId = $provider->keyById(InstallKeyProvider::KEY_ID);

        // Assert
        self::assertSame(StreamCipher::KEY_BYTES, strlen($first->bytes));
        self::assertSame($first->bytes, $second->bytes);
        self::assertSame($first->bytes, $byId?->bytes);
        self::assertStringNotContainsString($first->bytes, (string) $stored);
        self::assertNull($provider->keyById('group-4'));
    }

    public function testRotationMovesTheSealedKeyToTheNewSecretBox(): void
    {
        // Arrange
        $old = new SecretBox(base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES)));
        $new = new SecretBox(base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES)));
        $key = random_bytes(StreamCipher::KEY_BYTES);
        $stored = $old->encrypt($key);
        $appState = $this->createStub(AppStateService::class);
        $appState
            ->method('get')
            ->willReturnCallback(static function () use (&$stored): string {
                return $stored;
            });
        $appState
            ->method('set')
            ->willReturnCallback(static function (string $name, string $value) use (&$stored): void {
                $stored = $value;
            });
        $provider = new InstallKeyProvider($appState, $new);

        // Act
        $tally = $provider->reencrypt($old, $new, true);
        $again = $provider->reencrypt($old, $new, true);

        // Assert
        self::assertSame(['reencrypted' => 1, 'current' => 0], $tally);
        self::assertSame(['reencrypted' => 0, 'current' => 1], $again);
        self::assertSame($key, $provider->keyById(InstallKeyProvider::KEY_ID)?->bytes);
    }
}
