<?php declare(strict_types=1);

namespace App\DataHotfix\Hotfixes;

use App\DataHotfix\DataHotfixInterface;
use App\Service\AppStateService;
use Override;

readonly class RemoveLegacyFooterTitles implements DataHotfixInterface
{
    private const array LEGACY_KEYS = ['footer_col1_title', 'footer_col2_title', 'footer_col3_title', 'footer_col4_title'];

    public function __construct(
        private AppStateService $appState,
    ) {}

    #[Override]
    public function getIdentifier(): string
    {
        return '2026_11_29_remove_legacy_footer_titles';
    }

    #[Override]
    public function execute(): void
    {
        foreach (self::LEGACY_KEYS as $key) {
            $this->appState->remove($key);
        }
    }
}
