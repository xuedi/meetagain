<?php declare(strict_types=1);

namespace Plugin\Association;

use App\Anonymization\AnonymizerInterface;
use App\Anonymization\Claim;
use App\Anonymization\Context;
use App\Anonymization\Scrubber;
use Override;

readonly class Anonymizer implements AnonymizerInterface
{
    public function __construct(
        private Scrubber $scrubber,
    ) {}

    #[Override]
    public function getOrder(): int
    {
        return 40;
    }

    #[Override]
    public function getClaims(): array
    {
        return [
            Claim::columns('plg_association_organization', kept: ['scope_id', 'name', 'seat', 'register_court', 'register_number', 'jurisdiction']),
            Claim::columns('plg_association_bylaws', kept: ['label', 'parameters']),
            Claim::columns('plg_association_membership_type', kept: ['name']),
            Claim::columns('plg_association_office', kept: ['name', 'access']),
            Claim::columns('plg_association_term', kept: ['end_reason']),
            Claim::emptied('plg_association_claim'),
            Claim::emptied('plg_association_invitation'),
            Claim::columns('plg_association_member', rewritten: ['first_name', 'last_name', 'email'], cleared: ['phone', 'street', 'postal_code', 'city']),
            Claim::columns('plg_association_bulletin', rewritten: ['title', 'body'], kept: ['kind']),
        ];
    }

    #[Override]
    public function anonymize(Context $context): void
    {
        $members = $this->scrubber->rewrite('plg_association_member', [
            'first_name' => "'Member'",
            'last_name' => 'CAST(id AS CHAR)',
            'email' => sprintf('CASE WHEN email IS NULL THEN NULL ELSE %s END', $this->scrubber->address('member')),
        ]);
        $this->scrubber->clear('plg_association_member', 'phone', 'street', 'postal_code', 'city');
        $this->scrubber->empty('plg_association_claim');
        $this->scrubber->empty('plg_association_invitation');
        $bulletins = $this->scrubber->fill('plg_association_bulletin', 'title', 'body');

        $context->report(sprintf('register members: %d, bulletin texts: %d', $members, $bulletins));
    }
}
