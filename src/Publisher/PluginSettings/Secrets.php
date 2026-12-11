<?php declare(strict_types=1);

namespace App\Publisher\PluginSettings;

use App\DependencyInjection\SeesInactivePlugins;
use App\Service\Admin\PluginSettingsService;
use App\Service\Security\SecretBox;
use App\Service\Security\SecretBoxException;
use Generator;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

#[SeesInactivePlugins]
final readonly class Secrets
{
    /**
     * @param iterable<StoreInterface> $stores
     */
    public function __construct(
        private PluginSettingsService $descriptors,
        #[AutowireIterator(StoreInterface::class)]
        private iterable $stores,
    ) {}

    public function count(string $key): int
    {
        $count = 0;
        foreach ($this->records($key) as [, , $data]) {
            $count += count($this->secretValues($data));
        }

        return $count;
    }

    /**
     * @return array<string, array{reencrypted: int, current: int}>
     */
    public function reencrypt(SecretBox $from, SecretBox $to, bool $write): array
    {
        $tally = [];
        foreach ($this->descriptors->getProviders() as $key => $descriptor) {
            if (!$descriptor->createDefault() instanceof SecretKeysInterface) {
                continue;
            }

            $tally[$key] = ['reencrypted' => 0, 'current' => 0];
            foreach ($this->records($key) as [$store, $scopeId, $data]) {
                $values = $data->toArray();
                $changed = false;
                foreach ($this->secretValues($data) as $name => $value) {
                    try {
                        $moved = $to->reencrypt($from, $value);
                    } catch (SecretBoxException $exception) {
                        throw new SecretBoxException(
                            sprintf('Plugin settings "%s", %s scope: "%s" opens under neither key.', $key, $scopeId ?? 'global', $name),
                            previous: $exception,
                        );
                    }

                    if ($moved === null) {
                        ++$tally[$key]['current'];
                        continue;
                    }

                    $values[$name] = $moved;
                    $changed = true;
                    ++$tally[$key]['reencrypted'];
                }

                if ($write && $changed) {
                    $store->save($key, $data::fromArray($values), $scopeId);
                }
            }
        }

        return $tally;
    }

    public function forget(): int
    {
        $dropped = 0;
        foreach ($this->descriptors->getProviders() as $key => $descriptor) {
            if (!$descriptor->createDefault() instanceof SecretKeysInterface) {
                continue;
            }

            foreach ($this->records($key) as [$store, $scopeId, $data]) {
                $secrets = $this->secretValues($data);
                if ($secrets === []) {
                    continue;
                }

                $store->save($key, $data::fromArray(array_diff_key($data->toArray(), $secrets)), $scopeId);
                $dropped += count($secrets);
            }
        }

        return $dropped;
    }

    /**
     * @return Generator<array{StoreInterface, ?string, Data&SecretKeysInterface}>
     */
    private function records(string $key): Generator
    {
        foreach ($this->stores as $store) {
            foreach ($store->storedScopeIds($key) as $scopeId) {
                if ($this->owner($key, $scopeId) !== $store) {
                    continue;
                }

                $data = $store->load($key, $scopeId);
                if ($data instanceof Data && $data instanceof SecretKeysInterface) {
                    yield [$store, $scopeId, $data];
                }
            }
        }
    }

    private function owner(string $key, ?string $scopeId): ?StoreInterface
    {
        $best = null;
        foreach ($this->stores as $store) {
            if (!$store->supports($key, $scopeId)) {
                continue;
            }
            if ($best === null || $store->getPriority() > $best->getPriority()) {
                $best = $store;
            }
        }

        return $best;
    }

    /**
     * @return array<string, string>
     */
    private function secretValues(Data&SecretKeysInterface $data): array
    {
        $values = $data->toArray();
        $secrets = [];
        foreach ($data->getSecretKeys() as $name) {
            $value = $values[$name] ?? null;
            if (is_string($value) && $value !== '') {
                $secrets[$name] = $value;
            }
        }

        return $secrets;
    }
}
