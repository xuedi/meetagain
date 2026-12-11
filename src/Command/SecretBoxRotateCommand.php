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
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Input\StreamableInputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Translation\TranslatorInterface;

#[AsCommand(
    name: 'app:secretbox:rotate',
    description: 'Re-encrypts every stored secret from the old to the new key, both read from stdin; --check only reports',
)]
#[SeesInactivePlugins]
final class SecretBoxRotateCommand extends Command
{
    public const int INVALID_INPUT = 2;
    public const int NOTHING_TO_DO = 3;
    public const int UNREADABLE = 4;
    public const int WRONG_CONFIGURED_KEY = 5;

    public const string PLUGIN_SETTINGS_HOLDER = 'plugin_settings';

    private const string FORMAT_TEXT = 'text';
    private const string FORMAT_JSON = 'json';
    private const int FINGERPRINT_LENGTH = 12;

    private const array RESULTS = [
        Command::SUCCESS => 'done',
        self::INVALID_INPUT => 'invalid-input',
        self::NOTHING_TO_DO => 'nothing-to-do',
        self::UNREADABLE => 'unreadable',
        self::WRONG_CONFIGURED_KEY => 'wrong-configured-key',
    ];

    /**
     * @param iterable<SecretBoxConsumerInterface> $consumers
     */
    public function __construct(
        #[AutowireIterator(SecretBoxConsumerInterface::class)]
        private readonly iterable $consumers,
        private readonly Secrets $pluginSettings,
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
    protected function configure(): void
    {
        $this->addOption('check', null, InputOption::VALUE_NONE, 'Write nothing; report which values open under the old and the new key');
        $this->addOption('format', null, InputOption::VALUE_REQUIRED, 'text or json', self::FORMAT_TEXT);
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $check = (bool) $input->getOption('check');
        $format = (string) $input->getOption('format');
        $report = new SymfonyStyle($input, $output);
        $mode = $check ? 'check' : 'rotate';

        if ($format !== self::FORMAT_TEXT && $format !== self::FORMAT_JSON) {
            $report->error('--format is text or json. Nothing was changed.');

            return self::INVALID_INPUT;
        }

        $render = fn(int $code, string $message, array $keys = [], array $holders = []): int => $this->render($output, $report, $format, [
            'mode' => $mode,
            'code' => $code,
            'message' => $message,
            'keys' => $keys,
            'holders' => $holders,
        ]);

        $stream = $input instanceof StreamableInputInterface ? $input->getStream() : null;
        $stream ??= STDIN;
        if (stream_isatty($stream)) {
            return $render(self::INVALID_INPUT, 'Pipe the old and the new key in on stdin, never type them. Nothing was changed.');
        }

        $lines = preg_split('/\R/', trim((string) stream_get_contents($stream))) ?: [];
        $lines = array_map(trim(...), $lines);
        if (count($lines) !== 2 || in_array('', $lines, true)) {
            return $render(self::INVALID_INPUT, 'Stdin must hold two lines: the old key, then the new key. Nothing was changed.');
        }

        [$oldKey, $newKey] = $lines;
        if (hash_equals($oldKey, $newKey)) {
            return $render(self::INVALID_INPUT, 'The old and the new key are the same. Nothing was changed.');
        }

        try {
            $old = new SecretBox($oldKey);
            $new = new SecretBox($newKey);
        } catch (SecretBoxException) {
            return $render(self::INVALID_INPUT, sprintf(
                'Both keys must be base64-encoded %d-byte values. Nothing was changed.',
                SODIUM_CRYPTO_SECRETBOX_KEYBYTES,
            ));
        }

        $keys = [
            'old' => $this->fingerprint($oldKey),
            'new' => $this->fingerprint($newKey),
            'configured' => $this->fingerprint($this->configuredKey),
        ];

        $configuredIsNew = hash_equals($newKey, $this->configuredKey);
        $configuredIsOld = hash_equals($oldKey, $this->configuredKey);
        if (!$check && !$configuredIsNew) {
            $reason = $configuredIsOld ? 'is still the old key' : 'is neither of the two';

            return $render(
                self::WRONG_CONFIGURED_KEY,
                sprintf('The configured key %s: put the new key into APP_SECRET_BOX_KEY and restart first. Nothing was changed.', $reason),
                $keys,
            );
        }

        if ($check && !$configuredIsNew && !$configuredIsOld) {
            return $render(self::WRONG_CONFIGURED_KEY, 'The configured key is neither of the two.', $keys);
        }

        $holders = $this->pass($old, $new, false);
        $unreadable = 0;
        $underOld = 0;
        foreach ($holders as $holder) {
            $unreadable += $holder['unreadable'] ? 1 : 0;
            $underOld += $holder['old'];
        }

        if ($unreadable > 0) {
            return $render(
                self::UNREADABLE,
                sprintf('%d holder(s) store a value that opens under neither key. Nothing was changed.', $unreadable),
                $keys,
                $holders,
            );
        }

        if ($underOld === 0) {
            return $render(self::NOTHING_TO_DO, 'Every stored secret already opens under the new key.', $keys, $holders);
        }

        if ($check) {
            return $render(Command::SUCCESS, sprintf('%d stored secret(s) open under the old key and can be rotated.', $underOld), $keys, $holders);
        }

        $written = $this->connection->transactional(fn(): array => $this->pass($old, $new, true));
        $this->appStateCache->clear();

        return $render(Command::SUCCESS, 'Every stored secret opens under the new key.', $keys, $written);
    }

    /**
     * @return array<string, array{label: string, old: int, new: int, unreadable: bool}>
     */
    private function pass(SecretBox $from, SecretBox $to, bool $write): array
    {
        $holders = [];
        foreach ($this->consumers as $consumer) {
            $key = $consumer->getKey();
            $label = $this->translator->trans($key);
            try {
                $holders[$key] = $this->holder($label, $consumer->reencrypt($from, $to, $write));
            } catch (SecretBoxException $exception) {
                if ($write) {
                    throw $exception;
                }
                $holders[$key] = ['label' => $label, 'old' => 0, 'new' => 0, 'unreadable' => true];
            }
        }

        try {
            foreach ($this->pluginSettings->reencrypt($from, $to, $write) as $key => $counts) {
                $holders[self::PLUGIN_SETTINGS_HOLDER . '.' . $key] = $this->holder(sprintf('Plugin settings "%s"', $key), $counts);
            }
        } catch (SecretBoxException $exception) {
            if ($write) {
                throw $exception;
            }
            $holders[self::PLUGIN_SETTINGS_HOLDER] = ['label' => $exception->getMessage(), 'old' => 0, 'new' => 0, 'unreadable' => true];
        }

        return $holders;
    }

    /**
     * @param array{reencrypted: int, current: int} $counts
     *
     * @return array{label: string, old: int, new: int, unreadable: bool}
     */
    private function holder(string $label, array $counts): array
    {
        return ['label' => $label, 'old' => $counts['reencrypted'], 'new' => $counts['current'], 'unreadable' => false];
    }

    private function fingerprint(#[SensitiveParameter] string $key): string
    {
        return substr(hash('sha256', $key), 0, self::FINGERPRINT_LENGTH);
    }

    /**
     * @param array{
     *     mode: string,
     *     code: int,
     *     message: string,
     *     keys: array<string, string>,
     *     holders: array<string, array{label: string, old: int, new: int, unreadable: bool}>,
     * } $result
     */
    private function render(OutputInterface $output, SymfonyStyle $report, string $format, array $result): int
    {
        $code = $result['code'];

        if ($format === self::FORMAT_JSON) {
            $json = [
                'mode' => $result['mode'],
                'result' => self::RESULTS[$code],
                'exit_code' => $code,
                'message' => $result['message'],
                'keys' => (object) $result['keys'],
                'holders' => (object) $result['holders'],
            ];
            $output->writeln(json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

            return $code;
        }

        $fingerprints = [];
        foreach ($result['keys'] as $name => $fingerprint) {
            $fingerprints[] = [$name . ' key' => $fingerprint];
        }

        if ($fingerprints !== []) {
            $report->definitionList(...$fingerprints);
        }

        $rows = [];
        foreach ($result['holders'] as $holder) {
            $empty = ($holder['old'] + $holder['new']) === 0;
            if ($empty && !$holder['unreadable']) {
                continue;
            }
            $rows[] = [$holder['label'], $holder['old'], $holder['new'], $holder['unreadable'] ? 'opens under neither key' : ''];
        }

        if ($rows !== []) {
            $counts = $result['mode'] === 'check' ? ['Under old key', 'Under new key'] : ['Re-encrypted', 'Already current'];
            $report->table(['Holder', ...$counts, 'Problem'], $rows);
        }

        if ($code === Command::SUCCESS || $code === self::NOTHING_TO_DO) {
            $report->success($result['message']);

            return $code;
        }

        $report->error($result['message']);

        return $code;
    }
}
