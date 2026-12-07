<?php declare(strict_types=1);

namespace Plugin\Association\Activity\Messages;

use App\Activity\MessageAbstract;
use InvalidArgumentException;

class MinutesChanged extends MessageAbstract
{
    public const string TYPE = 'association.minutes_changed';

    public const string STARTED = 'started';
    public const string NOTES_SAVED = 'notes_saved';
    public const string SUBMITTED = 'submitted';
    public const string REOPENED = 'reopened';
    public const string SIGNED = 'signed';
    public const string FROZEN = 'frozen';
    public const string CORRECTION_STARTED = 'correction_started';

    private const array CHANGES = [
        self::STARTED,
        self::NOTES_SAVED,
        self::SUBMITTED,
        self::REOPENED,
        self::SIGNED,
        self::FROZEN,
        self::CORRECTION_STARTED,
    ];

    public function getType(): string
    {
        return self::TYPE;
    }

    public function validate(): MessageAbstract
    {
        $this->ensureHasKey('assembly_id');
        $this->ensureIsNumeric('assembly_id');
        $this->ensureHasKey('version');
        $this->ensureHasKey('change');
        if (!in_array($this->meta['change'], self::CHANGES, true)) {
            throw new InvalidArgumentException(sprintf("Unknown change '%s' in %s", (string) $this->meta['change'], self::TYPE));
        }

        return $this;
    }

    protected function renderText(): string
    {
        return $this->translator->trans('association_activity.minutes_' . $this->meta['change'], [
            '%id%' => (string) $this->meta['assembly_id'],
            '%version%' => (string) $this->meta['version'],
        ]);
    }
}
