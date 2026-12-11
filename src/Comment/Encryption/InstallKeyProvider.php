<?php declare(strict_types=1);

namespace App\Comment\Encryption;

use App\Service\AppStateService;
use App\Service\Security\SecretBox;
use App\Service\Security\SecretBoxConsumerInterface;
use Override;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: -1000)]
readonly class InstallKeyProvider implements KeyProviderInterface, SecretBoxConsumerInterface
{
    public const string KEY_ID = 'install';
    public const string STATE_KEY = 'comment_attachment_key';

    public function __construct(
        private AppStateService $appState,
        private SecretBox $secretBox,
    ) {}

    #[Override]
    public function keyForTarget(string $targetType, int $targetId): Key
    {
        $stored = $this->appState->get(self::STATE_KEY);
        if ($stored === null || $stored === '') {
            $generated = $this->secretBox->encrypt(random_bytes(StreamCipher::KEY_BYTES));
            $stored = $this->appState->setIfAbsent(self::STATE_KEY, $generated);
        }

        return new Key(self::KEY_ID, $this->secretBox->decrypt($stored));
    }

    #[Override]
    public function keyById(string $keyId): ?Key
    {
        if ($keyId !== self::KEY_ID) {
            return null;
        }

        $stored = $this->appState->get(self::STATE_KEY);
        if ($stored === null || $stored === '') {
            return null;
        }

        return new Key(self::KEY_ID, $this->secretBox->decrypt($stored));
    }

    public function forget(): void
    {
        $this->appState->remove(self::STATE_KEY);
    }

    #[Override]
    public function getKey(): string
    {
        return 'admin_secretbox.consumer_attachment_key';
    }

    #[Override]
    public function count(): int
    {
        $stored = $this->appState->get(self::STATE_KEY);

        return $stored === null || $stored === '' ? 0 : 1;
    }

    #[Override]
    public function reencrypt(SecretBox $from, SecretBox $to, bool $write): array
    {
        $stored = $this->appState->get(self::STATE_KEY);
        if ($stored === null || $stored === '') {
            return ['reencrypted' => 0, 'current' => 0];
        }

        $moved = $to->reencrypt($from, $stored);
        if ($moved === null) {
            return ['reencrypted' => 0, 'current' => 1];
        }

        if ($write) {
            $this->appState->set(self::STATE_KEY, $moved);
        }

        return ['reencrypted' => 1, 'current' => 0];
    }
}
