<?php declare(strict_types=1);

namespace App\Item\Location;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Offers existing places above the form for a new location. Provider chain: the first non-null markup wins, and with
 * no answer the form stands alone. A picker reports a choice with the browser event `location:picked`, whose detail
 * carries the id and name of a location that exists by then.
 */
#[AutoconfigureTag]
interface PickerInterface
{
    public function render(): ?string;
}
