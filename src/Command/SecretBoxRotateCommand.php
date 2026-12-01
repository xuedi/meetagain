<?php declare(strict_types=1);

namespace App\Command;

use App\DependencyInjection\SeesInactivePlugins;
use App\Publisher\PluginSettings\Secrets;
use App\Service\Security\SecretBox;
use App\Service\Security\SecretBoxConsumerInterface;
use App\Service\Security\SecretBoxException;
use Doctrine\DBAL\Connection;
use Override;
use Psr\Cache\CacheItemPoolInterface;
use SensitiveParameter;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\StreamableInputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Translation\TranslatorInterface;

#[AsCommand(
    name: 'app:secretbox:rotate',
    description: 'Re-encrypts every stored secret from the old key, read from stdin, to the configured APP_SECRET_BOX_KEY',
)]
#[SeesInactivePlugins]
final class SecretBoxRotateCommand extends Command
{
    /**
     * @param iterable<SecretBoxConsumerInterface> $consumers
     */
    public function __construct(
        #[AutowireIterator(SecretBoxConsumerInterface::class)]
        private readonly iterable $consumers,
        private readonly Secrets $pluginSettings,
        private readonly SecretBox $configured,
        private readonly Connection $connection,
        private readonly TranslatorInterface $translator,
        #[Autowire(service: 'cache.app_state')]
        private readonly CacheItemPoolInterface $appStateCache,
        #[SensitiveParameter]
        #[Autowire(env: 'APP_SECRET_BOX_KEY')]
        private readonly string $configuredKey,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $stream = $input instanceof StreamableInputInterface ? $input->getStream() : null;
        $stream ??= STDIN;
        if (stream_isatty($stream)) {
            $io->error('Pipe the old key in on stdin (`< old-key`), never type it. Nothing was changed.');

            return Command::FAILURE;
        }

        $oldKey = trim((string) stream_get_contents($stream));
        if (hash_equals($this->configuredKey, $oldKey)) {
            $io->error('The old key is the configured key. Nothing was changed.');

            return Command::FAILURE;
        }

        try {
            $from = new SecretBox($oldKey);
        } catch (SecretBoxException) {
            $io->error(sprintf('The old key is not a base64-encoded %d-byte value. Nothing was changed.', SODIUM_CRYPTO_SECRETBOX_KEYBYTES));

            return Command::FAILURE;
        }

        try {
            $this->pass($from, false);
        } catch (SecretBoxException $exception) {
            $io->error($exception->getMessage() . ' Nothing was changed.');

            return Command::FAILURE;
        }

        $tally = $this->connection->transactional(fn(): array => $this->pass($from, true));
        $this->appStateCache->clear();

        $rows = [];
        foreach ($tally as $holder => $counts) {
            if (($counts['reencrypted'] + $counts['current']) > 0) {
                $rows[] = [$holder, $counts['reencrypted'], $counts['current']];
            }
        }

        if ($rows === []) {
            $io->success('Nothing is stored encrypted.');

            return Command::SUCCESS;
        }

        $io->table(['Holder', 'Re-encrypted', 'Already current'], $rows);
        $io->success('Every stored secret opens under the configured key.');

        return Command::SUCCESS;
    }

    /**
     * @return array<string, array{reencrypted: int, current: int}>
     */
    private function pass(SecretBox $from, bool $write): array
    {
        $tally = [];
        foreach ($this->consumers as $consumer) {
            $holder = $this->translator->trans($consumer->getKey());
            try {
                $tally[$holder] = $consumer->reencrypt($from, $this->configured, $write);
            } catch (SecretBoxException $exception) {
                throw new SecretBoxException(sprintf('%s: a value opens under neither key.', $holder), previous: $exception);
            }
        }

        foreach ($this->pluginSettings->reencrypt($from, $this->configured, $write) as $key => $counts) {
            $tally['Plugin settings "' . $key . '"'] = $counts;
        }

        return $tally;
    }
}
