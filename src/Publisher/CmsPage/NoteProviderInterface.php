<?php declare(strict_types=1);

namespace App\Publisher\CmsPage;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Contributes markup below the body of a CMS page. Implementations are unioned; `null` contributes nothing.
 */
#[AutoconfigureTag]
interface NoteProviderInterface
{
    public function getNoteHtml(int $pageId, string $locale): ?string;
}
