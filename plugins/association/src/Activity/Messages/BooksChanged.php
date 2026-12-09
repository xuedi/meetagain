<?php declare(strict_types=1);

namespace Plugin\Association\Activity\Messages;

use App\Activity\MessageAbstract;
use InvalidArgumentException;

class BooksChanged extends MessageAbstract
{
    public const string TYPE = 'association.books_changed';

    public const string BOOKED = 'booked';
    public const string EDITED = 'edited';
    public const string REVERSED = 'reversed';
    public const string TRANSFERRED = 'transferred';
    public const string VOUCHER_ADDED = 'voucher_added';
    public const string VOUCHER_REMOVED = 'voucher_removed';
    public const string ACCOUNT_SAVED = 'account_saved';
    public const string CATEGORY_SAVED = 'category_saved';
    public const string BOX_OPENED = 'box_opened';
    public const string BOX_CLOSED = 'box_closed';
    public const string CASH_COUNTED = 'cash_counted';
    public const string CLOSED = 'closed';
    public const string REPORT_ISSUED = 'report_issued';
    public const string AUDIT_CONFIRMED = 'audit_confirmed';
    public const string ALLOWANCE_PAID = 'allowance_paid';
    public const string DECLARATION_SIGNED = 'declaration_signed';
    public const string EXPORTED = 'exported';
    public const string RESERVE_MOVED = 'reserve_moved';
    public const string HOLD_CHANGED = 'hold_changed';
    public const string RETENTION_RUN = 'retention_run';
    public const string LEGAL_VALUE_ADDED = 'legal_value_added';

    private const array CHANGES = [
        self::BOOKED,
        self::EDITED,
        self::REVERSED,
        self::TRANSFERRED,
        self::VOUCHER_ADDED,
        self::VOUCHER_REMOVED,
        self::ACCOUNT_SAVED,
        self::CATEGORY_SAVED,
        self::BOX_OPENED,
        self::BOX_CLOSED,
        self::CASH_COUNTED,
        self::CLOSED,
        self::REPORT_ISSUED,
        self::AUDIT_CONFIRMED,
        self::ALLOWANCE_PAID,
        self::DECLARATION_SIGNED,
        self::EXPORTED,
        self::RESERVE_MOVED,
        self::HOLD_CHANGED,
        self::RETENTION_RUN,
        self::LEGAL_VALUE_ADDED,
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
        foreach (['id', 'count'] as $key) {
            if (isset($this->meta[$key])) {
                $this->ensureIsNumeric($key);
            }
        }

        return $this;
    }

    protected function renderText(): string
    {
        return $this->translator->trans('association_activity.books_' . $this->meta['change'], [
            '%id%' => (string) ($this->meta['id'] ?? ''),
            '%voucher%' => (string) ($this->meta['voucher'] ?? ''),
            '%count%' => (int) ($this->meta['count'] ?? 0),
        ]);
    }
}
