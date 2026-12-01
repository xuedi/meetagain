<?php declare(strict_types=1);

namespace Plugin\Boardgames\Security;

use App\Publisher\PluginSettings\Secrets;
use App\Service\Security\SecretBox;
use App\Service\Security\SecretBoxConsumerInterface;
use Override;

final readonly class TokenConsumer implements SecretBoxConsumerInterface
{
    public function __construct(
        private Secrets $secrets,
    ) {}

    #[Override]
    public function getKey(): string
    {
        return 'boardgames_config.secretbox_label';
    }

    #[Override]
    public function count(): int
    {
        return $this->secrets->count('boardgames');
    }

    #[Override]
    public function reencrypt(SecretBox $from, SecretBox $to, bool $write): array
    {
        return ['reencrypted' => 0, 'current' => 0];
    }
}
