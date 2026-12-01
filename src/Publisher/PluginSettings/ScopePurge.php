<?php declare(strict_types=1);

namespace App\Publisher\PluginSettings;

use App\DependencyInjection\SeesInactivePlugins;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

#[SeesInactivePlugins]
final readonly class ScopePurge
{
    /**
     * @param iterable<ScopedDataInterface> $members
     */
    public function __construct(
        #[AutowireIterator(ScopedDataInterface::class)]
        private iterable $members,
    ) {}

    public function purge(string $scopeId): void
    {
        foreach ($this->members as $member) {
            $member->purgeScope($scopeId);
        }
    }
}
