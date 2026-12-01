<?php declare(strict_types=1);

namespace App\Service\Security;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Registers a subsystem as a consumer of SecretBox-encrypted values.
 * Implementations appear in the admin overview at /admin/system/secretbox.
 */
#[AutoconfigureTag]
interface SecretBoxConsumerInterface
{
    /** Translation key for the subsystem label shown in the admin overview. */
    public function getKey(): string;

    /** Number of currently stored encrypted records for this subsystem. */
    public function count(): int;

    /**
     * Moves every value the subsystem stores outside plugin settings from $from to $to. A value that already opens
     * under $to is counted as current and left alone; one that opens under neither throws SecretBoxException.
     * Without $write nothing is stored.
     *
     * @return array{reencrypted: int, current: int}
     */
    public function reencrypt(SecretBox $from, SecretBox $to, bool $write): array;
}
