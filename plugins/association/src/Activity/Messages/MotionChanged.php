<?php declare(strict_types=1);

namespace Plugin\Association\Activity\Messages;

use App\Activity\MessageAbstract;
use InvalidArgumentException;

class MotionChanged extends MessageAbstract
{
    public const string TYPE = 'association.motion_changed';

    public const string RECEIVED = 'received';
    public const string UPDATED = 'updated';
    public const string ADMITTED = 'admitted';
    public const string REFUSED = 'refused';
    public const string CARRIED = 'carried';
    public const string WITHDRAWN = 'withdrawn';
    public const string RETURNED = 'returned';

    private const array CHANGES = [
        self::RECEIVED,
        self::UPDATED,
        self::ADMITTED,
        self::REFUSED,
        self::CARRIED,
        self::WITHDRAWN,
        self::RETURNED,
    ];

    public function getType(): string
    {
        return self::TYPE;
    }

    public function validate(): MessageAbstract
    {
        $this->ensureHasKey('motion_id');
        $this->ensureIsNumeric('motion_id');
        $this->ensureHasKey('number');
        $this->ensureIsNumeric('number');
        $this->ensureHasKey('change');
        if (!in_array($this->meta['change'], self::CHANGES, true)) {
            throw new InvalidArgumentException(sprintf("Unknown change '%s' in %s", (string) $this->meta['change'], self::TYPE));
        }

        return $this;
    }

    protected function renderText(): string
    {
        return $this->translator->trans('association_activity.motion_' . $this->meta['change'], ['%number%' => (string) $this->meta['number']]);
    }
}
