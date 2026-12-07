<?php declare(strict_types=1);

namespace Plugin\Association\Activity\Messages;

use App\Activity\MessageAbstract;
use InvalidArgumentException;

class FinanceChanged extends MessageAbstract
{
    public const string TYPE = 'association.finance_changed';

    public const string SCHEDULE_SAVED = 'schedule_saved';
    public const string SCHEDULE_DELETED = 'schedule_deleted';
    public const string RUN_CREATED = 'run_created';
    public const string RUN_ISSUED = 'run_issued';
    public const string RUN_DELETED = 'run_deleted';
    public const string CHARGE_CREATED = 'charge_created';
    public const string CHARGE_CREDITED = 'charge_credited';
    public const string PAYMENT_RECORDED = 'payment_recorded';
    public const string MANDATE_RECORDED = 'mandate_recorded';
    public const string MANDATE_GRANTED = 'mandate_granted';
    public const string MANDATE_REVOKED = 'mandate_revoked';
    public const string COLLECTION_CREATED = 'collection_created';
    public const string COLLECTION_EXPORTED = 'collection_exported';
    public const string COLLECTION_BOOKED = 'collection_booked';
    public const string COLLECTION_DELETED = 'collection_deleted';
    public const string NOTICES_SENT = 'notices_sent';
    public const string STATEMENT_IMPORTED = 'statement_imported';
    public const string ENTRY_ASSIGNED = 'entry_assigned';
    public const string ENTRY_RELEASED = 'entry_released';
    public const string DEBIT_RETURNED = 'debit_returned';
    public const string REMINDERS_SENT = 'reminders_sent';
    public const string SETTINGS_SAVED = 'settings_saved';
    public const string EXEMPTION_RECORDED = 'exemption_recorded';
    public const string DONATION_RECORDED = 'donation_recorded';
    public const string DONATION_DELETED = 'donation_deleted';
    public const string DONOR_SAVED = 'donor_saved';
    public const string RECEIPT_ISSUED = 'receipt_issued';
    public const string RECEIPT_CANCELLED = 'receipt_cancelled';
    public const string BIRTH_DATE_CHANGED = 'birth_date_changed';

    private const array CHANGES = [
        self::SCHEDULE_SAVED,
        self::SCHEDULE_DELETED,
        self::RUN_CREATED,
        self::RUN_ISSUED,
        self::RUN_DELETED,
        self::CHARGE_CREATED,
        self::CHARGE_CREDITED,
        self::PAYMENT_RECORDED,
        self::MANDATE_RECORDED,
        self::MANDATE_GRANTED,
        self::MANDATE_REVOKED,
        self::COLLECTION_CREATED,
        self::COLLECTION_EXPORTED,
        self::COLLECTION_BOOKED,
        self::COLLECTION_DELETED,
        self::NOTICES_SENT,
        self::STATEMENT_IMPORTED,
        self::ENTRY_ASSIGNED,
        self::ENTRY_RELEASED,
        self::DEBIT_RETURNED,
        self::REMINDERS_SENT,
        self::SETTINGS_SAVED,
        self::EXEMPTION_RECORDED,
        self::DONATION_RECORDED,
        self::DONATION_DELETED,
        self::DONOR_SAVED,
        self::RECEIPT_ISSUED,
        self::RECEIPT_CANCELLED,
        self::BIRTH_DATE_CHANGED,
    ];

    public function getType(): string
    {
        return self::TYPE;
    }

    public function validate(): MessageAbstract
    {
        $this->ensureHasKey('change');
        if (!in_array($this->meta['change'], self::CHANGES, true)) {
            throw new InvalidArgumentException(sprintf("Unknown change '%s' in %s", (string) $this->meta['change'], self::TYPE));
        }
        foreach (['id', 'member_number', 'count'] as $key) {
            if (isset($this->meta[$key])) {
                $this->ensureIsNumeric($key);
            }
        }

        return $this;
    }

    protected function renderText(): string
    {
        return $this->translator->trans('association_activity.finance_' . $this->meta['change'], [
            '%id%' => (string) ($this->meta['id'] ?? ''),
            '%number%' => (string) ($this->meta['member_number'] ?? ''),
            '%count%' => (int) ($this->meta['count'] ?? 0),
        ]);
    }
}
