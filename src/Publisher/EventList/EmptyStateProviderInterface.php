<?php declare(strict_types=1);

namespace App\Publisher\EventList;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Supplies the markup shown in place of an event list that has no upcoming event in the locale.
 * First non-null wins; null defers to the next provider, then the page's own line.
 */
#[AutoconfigureTag]
interface EmptyStateProviderInterface
{
    public function getEmptyStateHtml(string $locale): ?string;
}
