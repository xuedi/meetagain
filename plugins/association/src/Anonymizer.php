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
            Claim::columns(
                'plg_association_organization',
                cleared: ['privacy_contact', 'data_protection_officer', 'recipients', 'technical_measures', 'notice_addendum'],
                kept: ['scope_id', 'name', 'seat', 'register_court', 'register_number', 'jurisdiction', 'virtual_enabled_by', 'board_virtual_enabled_by'],
            ),
            Claim::columns('plg_association_privacy_notice', rewritten: ['published_by'], kept: ['locale', 'body', 'checksum']),
            Claim::columns('plg_association_register_export', rewritten: ['exporter_name'], cleared: ['reason'], kept: ['fields']),
            Claim::columns('plg_association_register_import', rewritten: ['importer_name', 'file_name'], kept: ['profile', 'checksum', 'created_type_ids']),
            Claim::columns('plg_association_bylaws', kept: ['label', 'parameters']),
            Claim::columns('plg_association_membership_type', kept: ['name']),
            Claim::columns('plg_association_office', kept: ['name', 'access']),
            Claim::columns('plg_association_term', kept: ['end_reason']),
            Claim::emptied('plg_association_claim'),
            Claim::emptied('plg_association_invitation'),
            Claim::columns('plg_association_member', rewritten: ['first_name', 'last_name', 'email'], cleared: ['phone', 'street', 'postal_code', 'city']),
            Claim::columns('plg_association_bulletin', rewritten: ['title', 'body'], kept: ['kind']),
            Claim::columns('plg_association_assembly', rewritten: ['circular_wording'], cleared: ['access_instructions', 'place'], kept: ['title', 'locale']),
            Claim::columns('plg_association_agenda_item', rewritten: ['description'], kept: ['title']),
            Claim::columns('plg_association_motion', rewritten: ['title', 'wording', 'reasoning', 'refusal_reason'], kept: ['kind', 'channel', 'state']),
            Claim::columns(
                'plg_association_convocation',
                rewritten: ['body', 'checksum', 'dispatcher_name'],
                kept: ['locale', 'bylaws_label', 'jurisdiction', 'rulebook_version', 'dispatcher_office'],
            ),
            Claim::columns('plg_association_delivery', cleared: ['address', 'note']),
            Claim::columns(
                'plg_association_meeting',
                rewritten: ['chair_name', 'minute_taker_name'],
                kept: ['bylaws_label', 'jurisdiction', 'rulebook_version'],
            ),
            Claim::columns('plg_association_voter', rewritten: ['name'], kept: ['presence']),
            Claim::columns('plg_association_resolution', rewritten: ['wording', 'correction'], kept: ['kind', 'state', 'outcome', 'majority']),
            Claim::columns('plg_association_candidate', rewritten: ['name']),
            Claim::columns('plg_association_cast', cleared: ['document_checksum'], kept: ['choice']),
            Claim::columns('plg_association_exclusion', rewritten: ['reason']),
            Claim::columns('plg_association_demand', rewritten: ['purpose', 'reasons', 'initiator_name', 'refusal_reason']),
            Claim::columns('plg_association_supporter', rewritten: ['name']),
            Claim::columns(
                'plg_association_minutes',
                rewritten: ['notes', 'body', 'checksum', 'correction_reason'],
                kept: ['state', 'signers', 'locale', 'bylaws_label', 'jurisdiction', 'rulebook_version'],
            ),
            Claim::columns('plg_association_signature', rewritten: ['name', 'checksum'], kept: ['role', 'kind']),
            Claim::reference('plg_association_assent'),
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
        $this->scrubber->clear(
            'plg_association_organization',
            'privacy_contact',
            'data_protection_officer',
            'recipients',
            'technical_measures',
            'notice_addendum',
        );
        $this->scrubber->rewrite('plg_association_privacy_notice', ['published_by' => "CASE WHEN published_by = '' THEN '' ELSE 'Board' END"]);
        $exports = $this->scrubber->rewrite('plg_association_register_export', [
            'exporter_name' => "CASE WHEN exporter_name = '' THEN '' ELSE CONCAT('Exporter ', id) END",
        ]);
        $this->scrubber->clear('plg_association_register_export', 'reason');
        $imports = $this->scrubber->rewrite('plg_association_register_import', [
            'importer_name' => "CASE WHEN importer_name = '' THEN '' ELSE CONCAT('Importer ', id) END",
            'file_name' => "CONCAT('register-', id)",
        ]);
        $this->scrubber->empty('plg_association_claim');
        $this->scrubber->empty('plg_association_invitation');
        $bulletins = $this->scrubber->fill('plg_association_bulletin', 'title', 'body');
        $this->scrubber->clear('plg_association_assembly', 'access_instructions', 'place');
        $this->scrubber->fill('plg_association_assembly', 'circular_wording');
        $this->scrubber->fill('plg_association_agenda_item', 'description');
        $convocations = $this->scrubber->rewrite('plg_association_convocation', [
            'body' => "'<p>Anonymized</p>'",
            'checksum' => "''",
            'dispatcher_name' => "CONCAT('Board ', id)",
        ]);
        $deliveries = $this->scrubber->clear('plg_association_delivery', 'address', 'note');
        $motions = $this->scrubber->fill('plg_association_motion', 'title', 'wording', 'reasoning', 'refusal_reason');
        $this->scrubber->rewrite('plg_association_meeting', [
            'chair_name' => "CONCAT('Chair ', id)",
            'minute_taker_name' => "CASE WHEN minute_taker_name IS NULL THEN NULL ELSE CONCAT('Minutes ', id) END",
        ]);
        $voters = $this->scrubber->rewrite('plg_association_voter', ['name' => "CASE WHEN name = '' THEN '' ELSE CONCAT('Member ', member_number) END"]);
        $candidates = $this->scrubber->rewrite('plg_association_candidate', ['name' => "CASE WHEN name = '' THEN '' ELSE CONCAT('Candidate ', id) END"]);
        $resolutions = $this->scrubber->fill('plg_association_resolution', 'wording', 'correction');
        $this->scrubber->clear('plg_association_cast', 'document_checksum');
        $this->scrubber->fill('plg_association_exclusion', 'reason');
        $demands = $this->scrubber->fill('plg_association_demand', 'purpose', 'reasons', 'refusal_reason');
        $this->scrubber->rewrite('plg_association_demand', ['initiator_name' => "CASE WHEN initiator_name = '' THEN '' ELSE CONCAT('Member ', id) END"]);
        $supporters = $this->scrubber->rewrite('plg_association_supporter', [
            'name' => "CASE WHEN name = '' THEN '' ELSE CONCAT('Member ', member_number) END",
        ]);
        $minutes = $this->scrubber->rewrite('plg_association_minutes', [
            'notes' => "'[]'",
            'body' => "CASE WHEN body IS NULL THEN NULL ELSE '<p>Anonymized</p>' END",
            'checksum' => "CASE WHEN body IS NULL THEN NULL ELSE SHA2('<p>Anonymized</p>', 256) END",
            'correction_reason' => "CASE WHEN correction_reason IS NULL THEN NULL ELSE 'Anonymized' END",
        ]);
        $this->scrubber->rewrite('plg_association_signature', [
            'name' => "CONCAT('Signer ', id)",
            'checksum' => "SHA2('<p>Anonymized</p>', 256)",
        ]);

        $context->report(sprintf(
            'register members: %d, bulletin texts: %d, export log rows: %d, import log rows: %d, convocations: %d, delivery fields: %d, motion texts: %d, voters: %d, candidates: %d, resolution texts: %d, minutes: %d, demands: %d, supporters: %d',
            $members,
            $bulletins,
            $exports,
            $imports,
            $convocations,
            $deliveries,
            $motions,
            $voters,
            $candidates,
            $resolutions,
            $minutes,
            $demands,
            $supporters,
        ));
    }
}
