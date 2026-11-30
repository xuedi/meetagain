<?php declare(strict_types=1);

namespace App\Publisher\PluginSettings;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Implemented by plugins that keep their own rows under a settings scope id. When a scope ends, every
 * implementation deletes everything it keeps for that id, whether or not its plugin is active.
 */
#[AutoconfigureTag]
interface ScopedDataInterface
{
    public function purgeScope(string $scopeId): void;
}
