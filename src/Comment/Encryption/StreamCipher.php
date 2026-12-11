<?php declare(strict_types=1);

namespace App\Comment\Encryption;

use RuntimeException;
use SensitiveParameter;
use UnexpectedValueException;

readonly class StreamCipher
{
    public const int CHUNK_BYTES = 65536;
    public const int KEY_BYTES = SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES;

    /**
     * @param resource $plain
     * @return resource the sealed bytes, rewound
     */
    public function encrypt($plain, #[SensitiveParameter] string $key)
    {
        [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
        $sealed = $this->tempStream();
        fwrite($sealed, $header);

        $current = $this->read($plain, self::CHUNK_BYTES);
        while (true) {
            $next = $this->read($plain, self::CHUNK_BYTES);
            $isLast = $next === '';
            $tag = $isLast ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE;
            fwrite($sealed, sodium_crypto_secretstream_xchacha20poly1305_push($state, $current, '', $tag));
            if ($isLast) {
                break;
            }
            $current = $next;
        }

        rewind($sealed);

        return $sealed;
    }

    /**
     * @param resource $sealed
     * @return resource the plain bytes, rewound; every chunk is authenticated before it is returned
     * @throws UnexpectedValueException when a chunk fails authentication or the stream is cut short
     */
    public function decrypt($sealed, #[SensitiveParameter] string $key)
    {
        $header = $this->read($sealed, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);
        if (strlen($header) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES) {
            throw new UnexpectedValueException('The sealed file has no complete header.');
        }

        $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($header, $key);
        $plain = $this->tempStream();
        $isFinal = false;
        $blockBytes = self::CHUNK_BYTES + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES;
        while (($block = $this->read($sealed, $blockBytes)) !== '') {
            if ($isFinal) {
                throw new UnexpectedValueException('The sealed file carries data after its final chunk.');
            }
            $opened = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $block);
            if ($opened === false) {
                throw new UnexpectedValueException('A chunk of the sealed file failed authentication.');
            }
            [$chunk, $tag] = $opened;
            fwrite($plain, $chunk);
            $isFinal = $tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL;
        }

        if (!$isFinal) {
            throw new UnexpectedValueException('The sealed file ends before its final chunk.');
        }

        rewind($plain);

        return $plain;
    }

    public function encryptString(string $plain, #[SensitiveParameter] string $key): string
    {
        $source = $this->tempStream();
        fwrite($source, $plain);
        rewind($source);

        return (string) stream_get_contents($this->encrypt($source, $key));
    }

    public function decryptString(string $sealed, #[SensitiveParameter] string $key): string
    {
        $source = $this->tempStream();
        fwrite($source, $sealed);
        rewind($source);

        return (string) stream_get_contents($this->decrypt($source, $key));
    }

    /**
     * @param resource $stream
     */
    private function read($stream, int $length): string
    {
        $buffer = '';
        while (strlen($buffer) < $length && !feof($stream)) {
            $part = fread($stream, $length - strlen($buffer));
            if ($part === false || $part === '') {
                break;
            }
            $buffer .= $part;
        }

        return $buffer;
    }

    /**
     * @return resource
     */
    private function tempStream()
    {
        $stream = fopen('php://temp', 'w+b');
        if ($stream === false) {
            throw new RuntimeException('A temporary stream could not be opened.');
        }

        return $stream;
    }
}
