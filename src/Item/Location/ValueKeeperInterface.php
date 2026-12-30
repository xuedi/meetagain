<?php declare(strict_types=1);

namespace App\Item\Location;

use App\Entity\Location;
use App\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Keeps a location's values somewhere other than in its row. Provider chain: the first one with a non-null notice
 * takes the location, and with no answer the row is edited directly.
 */
#[AutoconfigureTag]
interface ValueKeeperInterface
{
    /** Pre-translated text above the edit form; null when this location is not kept here. */
    public function getNotice(int $locationId): ?string;

    /**
     * Takes the edited values, which are never written into the row by the caller.
     *
     * @return string the pre-translated message for the user
     */
    public function save(int $locationId, Location $edited, User $user): string;

    /** What the row held before it was kept here, for an export; never persisted. */
    public function getOriginal(int $locationId): Location;
}
