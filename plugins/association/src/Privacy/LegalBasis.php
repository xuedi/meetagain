<?php declare(strict_types=1);

namespace Plugin\Association\Privacy;

enum LegalBasis: string
{
    case Contract = 'contract';
    case Consent = 'consent';
    case LegitimateInterest = 'legitimate_interest';
    case LegalObligation = 'legal_obligation';

    public function label(): string
    {
        return 'association_privacy.basis_' . $this->value;
    }
}
