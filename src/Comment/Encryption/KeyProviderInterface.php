<?php declare(strict_types=1);

namespace App\Comment\Encryption;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Supplies the keys comment attachments are encrypted under. Providers are asked in priority order and the first
 * non-null answer wins. A key id is opaque to core and stored on every attachment row.
 */
#[AutoconfigureTag]
interface KeyProviderInterface
{
    /** The key a new file on this target is encrypted under, generated on first use; null when this provider does not answer for the target. */
    public function keyForTarget(string $targetType, int $targetId): ?Key;

    /** The stored key with this id; null when this provider does not own the id or the key is gone. */
    public function keyById(string $keyId): ?Key;
}
