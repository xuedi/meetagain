<?php declare(strict_types=1);

namespace Plugin\Association\DataHotfix\Hotfixes;

use App\DataHotfix\DataHotfixInterface;
use Module\Email\Contract\TemplatesInterface;
use Override;
use Plugin\Association\Emails\DeclarationCopy;
use Plugin\Association\Emails\DeclarationRequest;
use Plugin\Association\Emails\ReceiptReady;

readonly class ResetFinanceLinkTemplates implements DataHotfixInterface
{
    public function __construct(
        private TemplatesInterface $templates,
    ) {}

    #[Override]
    public function getIdentifier(): string
    {
        return 'association_2026_12_09_reset_finance_link_templates';
    }

    #[Override]
    public function execute(): void
    {
        foreach ([ReceiptReady::IDENTIFIER, DeclarationRequest::IDENTIFIER, DeclarationCopy::IDENTIFIER] as $identifier) {
            $this->templates->resetToDefault($identifier);
        }
    }
}
