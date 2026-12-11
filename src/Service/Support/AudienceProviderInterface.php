<?php declare(strict_types=1);

namespace App\Service\Support;

use App\Enum\SupportAudience;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag]
interface AudienceProviderInterface
{
    /**
     * Fixes the audience of a request sent in the current HTTP request; the first non-null answer wins and the contact
     * form then omits the choice. Null hands on, and with no answer the sender chooses.
     */
    public function getAudience(): ?SupportAudience;
}
