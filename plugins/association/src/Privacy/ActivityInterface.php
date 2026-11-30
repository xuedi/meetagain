<?php declare(strict_types=1);

namespace Plugin\Association\Privacy;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * One processing activity of the association, as the privacy notice and the record of processing activities name
 * it. Every activity is unioned; the order of the tagged services is the order on the page.
 */
#[AutoconfigureTag]
interface ActivityInterface
{
    public function activity(): Activity;
}
