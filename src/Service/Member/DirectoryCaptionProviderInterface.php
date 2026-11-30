<?php declare(strict_types=1);

namespace App\Service\Member;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Renders a caption beside the member directory headline. The first non-null result wins; the output is not escaped.
 */
#[AutoconfigureTag]
interface DirectoryCaptionProviderInterface
{
    public function getDirectoryCaptionHtml(): ?string;
}
