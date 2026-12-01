<?php declare(strict_types=1);

namespace App\Service\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

readonly class SecretBox
{
    public const array PUBLISHED_KEYS = [
        'ZQu5U3lD+Cz9mAC8RBXM0G39yDGZ1dYdxP7B5fkB7kc=',
        'ACgMr4NtZlF+FO5j4e0pKPDFslJhkM5NTvJ4hcbfNEA=',
        'WRHkc/i5wAQrDIaj4JV2m8fjhyQIlwGqduPWJtorZ/s=',
    ];

    private string $key;

    public function __construct(#[Autowire(env: 'APP_SECRET_BOX_KEY')] string $base64Key)
    {
        $decoded = base64_decode($base64Key, strict: true);

        if ($decoded === false || strlen($decoded) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new SecretBoxException(sprintf('APP_SECRET_BOX_KEY must be a base64-encoded %d-byte value.', SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
        }

        $this->key = $decoded;
    }

    public function encrypt(string $cleartext): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $ciphertext = sodium_crypto_secretbox($cleartext, $nonce, $this->key);

        return base64_encode($nonce . $ciphertext);
    }

    public function decrypt(string $encoded): string
    {
        $raw = base64_decode($encoded, strict: true);

        if ($raw === false || strlen($raw) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            throw new SecretBoxException('Invalid encoded value: base64 decode failed or value is too short.');
        }

        return $this->open($raw) ?? throw new SecretBoxException('Decryption failed: ciphertext is corrupted or the key is wrong.');
    }

    public function reencrypt(SecretBox $from, string $encoded): ?string
    {
        $raw = base64_decode($encoded, strict: true);
        if ($raw !== false && strlen($raw) >= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES && $this->open($raw) !== null) {
            return null;
        }

        return $this->encrypt($from->decrypt($encoded));
    }

    private function open(string $raw): ?string
    {
        $nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $ciphertext = substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $cleartext = sodium_crypto_secretbox_open($ciphertext, $nonce, $this->key);

        return $cleartext === false ? null : $cleartext;
    }
}
