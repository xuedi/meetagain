<?php declare(strict_types=1);

namespace App\Publisher\PageHeading;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Supplies the H1 of a list page for a context; null defers to the next provider, then the page's own heading.
 */
#[AutoconfigureTag]
interface PageHeadingProviderInterface
{
    public function getPageHeading(string $context): ?string;
}
