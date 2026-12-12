<?php declare(strict_types=1);

namespace Plugin\Association;

use App\Anonymization\AnonymizerInterface;
use App\Anonymization\Claim;
use App\Anonymization\Context;
use App\Anonymization\Scrubber;
use App\Service\Security\SecretBoxException;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Plugin\Association\Entity\CashCount;
use Plugin\Association\Repository\OrganizationRepository;
use Plugin\Association\Security\FinanceCipher;
use Plugin\Association\Sepa\Iban;
use Plugin\Association\Service\CashService;
use Plugin\Association\Service\ClosingService;

readonly class Anonymizer implements AnonymizerInterface
{
    private const string UNREADABLE_IBAN = 'DE00000000000000000000';

    public function __construct(
        private Scrubber $scrubber,
        private Connection $connection,
        private FinanceCipher $cipher,
        private Iban $iban,
        private EntityManagerInterface $entityManager,
        private OrganizationRepository $organizations,
        private ClosingService $closings,
        private CashService $cash,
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
                kept: [
                    'scope_id',
                    'name',
                    'seat',
                    'register_court',
                    'register_number',
                    'jurisdiction',
                    'virtual_enabled_by',
                    'board_virtual_enabled_by',
                    'postal_address',
                    'currency',
                    'creditor_id',
                    'creditor_name',
                    'iban',
                    'bic',
                    'reference_prefix',
                    'dunning_fees',
                ],
            ),
            Claim::columns('plg_association_legal_value', rewritten: ['created_by'], cleared: ['note'], kept: ['jurisdiction', 'legal_key']),
            Claim::columns('plg_association_money_account', kept: ['name', 'iban', 'export_account']),
            Claim::columns('plg_association_category', kept: ['name', 'sphere', 'role', 'export_account']),
            Claim::columns('plg_association_booking', rewritten: ['text', 'counterparty', 'created_by'], kept: ['currency', 'sphere']),
            Claim::columns('plg_association_booking_revision', rewritten: ['previous', 'changed_by']),
            Claim::emptied('plg_association_voucher'),
            Claim::columns('plg_association_closing', rewritten: ['checksum', 'previous_checksum', 'closed_by']),
            Claim::columns('plg_association_cash_count', rewritten: ['counted_by', 'witness', 'checksum'], kept: ['denominations']),
            Claim::columns(
                'plg_association_report',
                rewritten: ['body', 'checksum', 'issued_by', 'drafted_by', 'scope', 'findings'],
                kept: ['bylaws_version', 'rulebook_version'],
            ),
            Claim::columns('plg_association_audit_confirmation', rewritten: ['recorded_by']),
            Claim::columns('plg_association_allowance', rewritten: ['activity', 'created_by'], kept: ['kind']),
            Claim::columns('plg_association_allowance_declaration', rewritten: ['body', 'checksum', 'recorded_by'], kept: ['kind']),
            Claim::columns('plg_association_reserve', rewritten: ['purpose'], kept: ['kind', 'name']),
            Claim::columns('plg_association_reserve_movement', rewritten: ['note', 'recorded_by']),
            Claim::columns('plg_association_retention_hold', rewritten: ['note', 'created_by']),
            Claim::columns('plg_association_books_export', rewritten: ['exported_by'], kept: ['exporter']),
            Claim::columns('plg_association_privacy_notice', rewritten: ['published_by'], kept: ['locale', 'body', 'checksum']),
            Claim::columns('plg_association_register_export', rewritten: ['exporter_name'], cleared: ['reason'], kept: ['fields']),
            Claim::columns('plg_association_register_import', rewritten: ['importer_name', 'file_name'], kept: ['profile', 'checksum', 'created_type_ids']),
            Claim::columns('plg_association_bylaws', kept: ['label', 'parameters']),
            Claim::columns('plg_association_membership_type', kept: ['name']),
            Claim::columns('plg_association_office', kept: ['name', 'access']),
            Claim::columns('plg_association_term', kept: ['end_reason']),
            Claim::emptied('plg_association_claim'),
            Claim::emptied('plg_association_invitation'),
            Claim::columns(
                'plg_association_member',
                rewritten: ['first_name', 'last_name', 'email', 'birth_date'],
                cleared: ['phone', 'street', 'postal_code', 'city'],
            ),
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
            Claim::columns('plg_association_dues_schedule', kept: ['label']),
            Claim::columns('plg_association_dues_rate'),
            Claim::columns('plg_association_dues_run', rewritten: ['issued_by', 'exclusions']),
            Claim::columns('plg_association_charge', rewritten: ['description', 'note'], kept: ['reference', 'currency']),
            Claim::columns('plg_association_allocation', rewritten: ['note'], kept: ['return_reason']),
            Claim::columns('plg_association_mandate', rewritten: ['holder', 'iban', 'revoke_reason'], kept: ['reference', 'bic', 'unusable_reason']),
            Claim::columns('plg_association_collection', rewritten: ['file', 'checksum', 'exported_by'], kept: ['message_id']),
            Claim::columns('plg_association_debit', kept: ['end_to_end_id', 'return_reason']),
            Claim::columns('plg_association_notice'),
            Claim::columns('plg_association_bank_statement', rewritten: ['imported_by'], kept: ['account', 'format', 'checksum']),
            Claim::columns(
                'plg_association_bank_entry',
                rewritten: ['counterparty_name', 'counterparty_iban', 'remittance'],
                kept: ['fingerprint', 'bank_reference', 'currency', 'end_to_end_id', 'mandate_reference', 'return_reason', 'suggested_charges'],
            ),
            Claim::columns('plg_association_contact', rewritten: ['name', 'email'], cleared: ['street', 'postal_code', 'city']),
            Claim::columns('plg_association_donation', rewritten: ['description', 'valuation']),
            Claim::columns(
                'plg_association_receipt',
                rewritten: ['body', 'checksum', 'issued_by', 'cancel_reason'],
                kept: ['template_version', 'rulebook_version', 'exemption'],
            ),
            Claim::columns(
                'plg_association_exemption_notice',
                rewritten: ['recorded_by', 'correction_reason'],
                kept: ['tax_office', 'tax_number', 'assessment_period', 'purposes'],
            ),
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

        $finance = $this->anonymizeFinances() + $this->anonymizeBooks();

        $context->report(sprintf(
            'finance rows: %d, register members: %d, bulletin texts: %d, export log rows: %d, import log rows: %d, convocations: %d, delivery fields: %d, motion texts: %d, voters: %d, candidates: %d, resolution texts: %d, minutes: %d, demands: %d, supporters: %d',
            $finance,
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

    private function anonymizeFinances(): int
    {
        $placeholder = '<p>Anonymized</p>';
        $count = $this->scrubber->rewrite('plg_association_dues_run', [
            'issued_by' => "CASE WHEN issued_by IS NULL THEN NULL ELSE CONCAT('Treasurer ', id) END",
        ]);
        $count += $this->scrubber->rewrite('plg_association_charge', ['description' => "'Anonymized'"], "kind IN ('manual', 'credit')");
        $count += $this->scrubber->fill('plg_association_charge', 'note');
        $count += $this->scrubber->fill('plg_association_allocation', 'note');
        $count += $this->scrubber->rewrite('plg_association_mandate', [
            'holder' => "CONCAT('Holder ', id)",
            'revoke_reason' => "CASE WHEN revoke_reason IS NULL OR revoke_reason = 'replaced' THEN revoke_reason ELSE 'Anonymized' END",
        ]);
        $count += $this->scrubber->rewrite(
            'plg_association_collection',
            ['file' => ':file', 'checksum' => 'SHA2(:file, 256)', 'exported_by' => "CONCAT('Treasurer ', id)"],
            'file IS NOT NULL',
            ['file' => '<Document/>'],
        );
        $count += $this->scrubber->rewrite('plg_association_bank_statement', ['imported_by' => "CONCAT('Treasurer ', id)"]);
        $count += $this->scrubber->rewrite('plg_association_bank_entry', [
            'counterparty_name' => "CASE WHEN counterparty_name IS NULL THEN NULL ELSE CONCAT('Party ', id) END",
        ]);
        $count += $this->scrubber->fill('plg_association_bank_entry', 'remittance');
        $count += $this->scrubber->rewrite('plg_association_contact', [
            'name' => "CONCAT('Contact ', id)",
            'email' => sprintf('CASE WHEN email IS NULL THEN NULL ELSE %s END', $this->scrubber->address('contact')),
        ]);
        $this->scrubber->clear('plg_association_contact', 'street', 'postal_code', 'city');
        $count += $this->scrubber->fill('plg_association_donation', 'description', 'valuation');
        $count += $this->scrubber->rewrite(
            'plg_association_receipt',
            [
                'body' => ':body',
                'checksum' => 'SHA2(:body, 256)',
                'issued_by' => "CONCAT('Treasurer ', id)",
                'cancel_reason' => "CASE WHEN cancel_reason IS NULL THEN NULL ELSE 'Anonymized' END",
            ],
            '1 = 1',
            ['body' => $placeholder],
        );
        $count += $this->scrubber->rewrite('plg_association_exemption_notice', [
            'recorded_by' => "CONCAT('Treasurer ', id)",
            'correction_reason' => "CASE WHEN correction_reason IS NULL THEN NULL ELSE 'Anonymized' END",
        ]);
        $count += $this->rewriteExclusions();
        $fakeIban = fn(string $iban): string => $this->iban->fake($iban);
        $count += $this->rewriteEncrypted('plg_association_mandate', 'iban', $fakeIban, self::UNREADABLE_IBAN);
        $count += $this->rewriteEncrypted('plg_association_bank_entry', 'counterparty_iban', $fakeIban, self::UNREADABLE_IBAN);

        return $count + $this->rewriteEncrypted('plg_association_member', 'birth_date', $this->shiftBirthDate(...), null);
    }

    private function anonymizeBooks(): int
    {
        $placeholder = '<p>Anonymized</p>';
        $count = $this->scrubber->empty('plg_association_voucher');
        $count += $this->scrubber->rewrite('plg_association_legal_value', ['created_by' => "CONCAT('Admin ', id)"]);
        $this->scrubber->clear('plg_association_legal_value', 'note');
        $count += $this->scrubber->rewrite('plg_association_booking', [
            'text' => "CONCAT('Booking ', voucher_year, '-', voucher_sequence)",
            'counterparty' => "CASE WHEN counterparty IS NULL THEN NULL ELSE CONCAT('Party ', id) END",
            'created_by' => "CONCAT('Treasurer ', id)",
        ]);
        $count += $this->scrubber->rewrite('plg_association_booking_revision', ['previous' => "'{}'", 'changed_by' => "CONCAT('Treasurer ', id)"]);
        $count += $this->scrubber->rewrite('plg_association_cash_count', [
            'counted_by' => "CONCAT('Counter ', id)",
            'witness' => "CASE WHEN witness IS NULL THEN NULL ELSE CONCAT('Witness ', id) END",
        ]);
        $count += $this->scrubber->rewrite(
            'plg_association_report',
            [
                'body' => 'CASE WHEN body IS NULL THEN NULL ELSE :body END',
                'checksum' => 'CASE WHEN body IS NULL THEN NULL ELSE SHA2(:body, 256) END',
                'issued_by' => "CASE WHEN issued_by IS NULL THEN NULL ELSE CONCAT('Treasurer ', id) END",
                'drafted_by' => "CONCAT('Treasurer ', id)",
            ],
            '1 = 1',
            ['body' => $placeholder],
        );
        $count += $this->scrubber->fill('plg_association_report', 'scope', 'findings');
        $count += $this->scrubber->rewrite('plg_association_audit_confirmation', ['recorded_by' => "CONCAT('Auditor ', id)"]);
        $count += $this->scrubber->fill('plg_association_allowance', 'activity');
        $count += $this->scrubber->rewrite('plg_association_allowance', ['created_by' => "CONCAT('Treasurer ', id)"]);
        $count += $this->scrubber->rewrite(
            'plg_association_allowance_declaration',
            [
                'body' => 'CASE WHEN body IS NULL THEN NULL ELSE :body END',
                'checksum' => 'CASE WHEN body IS NULL THEN NULL ELSE SHA2(:body, 256) END',
                'recorded_by' => "CASE WHEN recorded_by IS NULL THEN NULL ELSE CONCAT('Treasurer ', id) END",
            ],
            '1 = 1',
            ['body' => $placeholder],
        );
        $count += $this->scrubber->fill('plg_association_reserve', 'purpose');
        $count += $this->scrubber->fill('plg_association_reserve_movement', 'note');
        $count += $this->scrubber->rewrite('plg_association_reserve_movement', ['recorded_by' => "CONCAT('Treasurer ', id)"]);
        $count += $this->scrubber->fill('plg_association_retention_hold', 'note');
        $count += $this->scrubber->rewrite('plg_association_retention_hold', ['created_by' => "CONCAT('Treasurer ', id)"]);
        $count += $this->scrubber->rewrite('plg_association_books_export', ['exported_by' => "CONCAT('Treasurer ', id)"]);
        $count += $this->scrubber->rewrite('plg_association_closing', ['closed_by' => "CONCAT('Treasurer ', id)"]);
        $this->resealCounts();
        $this->resealClosings();

        return $count;
    }

    private function resealCounts(): void
    {
        foreach ($this->entityManager->getRepository(CashCount::class)->findAll() as $count) {
            $count->seal($this->cash->checksum($count));
        }
        $this->entityManager->flush();
    }

    private function resealClosings(): void
    {
        $this->entityManager->clear();
        foreach ($this->organizations->findAll() as $organization) {
            $this->closings->reseal($organization);
        }
        $this->entityManager->flush();
    }

    private function rewriteExclusions(): int
    {
        $count = 0;
        $rows = $this->connection->fetchAllAssociative("SELECT id, exclusions FROM plg_association_dues_run WHERE exclusions <> '[]' AND exclusions <> '{}'");
        foreach ($rows as $row) {
            $exclusions = json_decode((string) $row['exclusions'], true);
            if (!is_array($exclusions)) {
                continue;
            }
            $rewritten = [];
            foreach (array_keys($exclusions) as $number) {
                $rewritten[$number] = 'Anonymized';
            }
            $count += $this->connection->update(
                'plg_association_dues_run',
                ['exclusions' => json_encode($rewritten, JSON_THROW_ON_ERROR)],
                ['id' => $row['id']],
            );
        }

        return $count;
    }

    /**
     * @param callable(string): string $rewrite
     */
    private function rewriteEncrypted(string $table, string $column, callable $rewrite, ?string $unreadable): int
    {
        $count = 0;
        $rows = $this->connection->fetchAllAssociative(sprintf('SELECT id, %1$s AS value FROM %2$s WHERE %1$s IS NOT NULL', $column, $table));
        foreach ($rows as $row) {
            try {
                $cleartext = $this->cipher->decrypt((string) $row['value']);
            } catch (SecretBoxException) {
                $cleartext = $unreadable;
            }
            $sealed = $cleartext === null ? null : $this->cipher->encrypt($rewrite($cleartext));
            $count += $this->connection->update($table, [$column => $sealed], ['id' => $row['id']]);
        }

        return $count;
    }

    private function shiftBirthDate(string $birthDate): string
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $birthDate);
        if ($date === false) {
            return $birthDate;
        }
        $day = random_int(1, (int) $date->format('t'));

        return sprintf('%s%02d', $date->format('Y-m-'), $day);
    }
}
