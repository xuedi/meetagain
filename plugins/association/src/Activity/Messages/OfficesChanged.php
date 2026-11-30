<?php declare(strict_types=1);

namespace Plugin\Association\Activity\Messages;

use App\Activity\MessageAbstract;
use InvalidArgumentException;

class OfficesChanged extends MessageAbstract
{
    public const string TYPE = 'association.offices_changed';

    public const string OFFICE_CREATED = 'office_created';
    public const string OFFICE_UPDATED = 'office_updated';
    public const string OFFICE_DELETED = 'office_deleted';
    public const string TERM_APPOINTED = 'term_appointed';
    public const string TERM_ENDED = 'term_ended';
    public const string TERM_DELETED = 'term_deleted';

    private const array CHANGES = [
        self::OFFICE_CREATED,
        self::OFFICE_UPDATED,
        self::OFFICE_DELETED,
        self::TERM_APPOINTED,
        self::TERM_ENDED,
        self::TERM_DELETED,
    ];

    public function getType(): string
    {
        return self::TYPE;
    }

    public function validate(): MessageAbstract
    {
        $this->ensureHasKey('office_id');
        $this->ensureIsNumeric('office_id');
        $this->ensureHasKey('office');
        $this->ensureHasKey('change');
        if (!in_array($this->meta['change'], self::CHANGES, true)) {
            throw new InvalidArgumentException(sprintf("Unknown change '%s' in %s", (string) $this->meta['change'], self::TYPE));
        }
        if (isset($this->meta['member_number'])) {
            $this->ensureIsNumeric('member_number');
        }

        return $this;
    }

    protected function renderText(): string
    {
        return $this->translator->trans('association_activity.' . $this->meta['change'], [
            '%office%' => (string) $this->meta['office'],
            '%number%' => (string) ($this->meta['member_number'] ?? ''),
        ]);
    }
}
