<?php declare(strict_types=1);

namespace Plugin\Association\Activity\Messages;

use App\Activity\MessageAbstract;
use InvalidArgumentException;

class ResolutionChanged extends MessageAbstract
{
    public const string TYPE = 'association.resolution_changed';

    public const string MEETING_OPENED = 'meeting_opened';
    public const string MEETING_CLOSED = 'meeting_closed';
    public const string PROXY_GRANTED = 'proxy_granted';
    public const string PROXY_REVOKED = 'proxy_revoked';
    public const string PREPARED = 'prepared';
    public const string DROPPED = 'dropped';
    public const string VOTE_OPENED = 'vote_opened';
    public const string COUNTED = 'counted';
    public const string CAST = 'cast';
    public const string DECIDED = 'decided';
    public const string AWAITING = 'awaiting';
    public const string ASSENTED = 'assented';
    public const string CORRECTED = 'corrected';
    public const string SECOND_ROUND = 'second_round';
    public const string ANSWERED = 'answered';
    public const string APPLIED = 'applied';
    public const string EXCLUDED = 'excluded';
    public const string EXCLUSION_LIFTED = 'exclusion_lifted';
    public const string REPLY_RECORDED = 'reply_recorded';
    public const string CIRCULAR_CANCELLED = 'circular_cancelled';

    private const array CHANGES = [
        self::MEETING_OPENED,
        self::MEETING_CLOSED,
        self::PROXY_GRANTED,
        self::PROXY_REVOKED,
        self::PREPARED,
        self::DROPPED,
        self::VOTE_OPENED,
        self::COUNTED,
        self::CAST,
        self::DECIDED,
        self::AWAITING,
        self::ASSENTED,
        self::CORRECTED,
        self::SECOND_ROUND,
        self::ANSWERED,
        self::APPLIED,
        self::EXCLUDED,
        self::EXCLUSION_LIFTED,
        self::REPLY_RECORDED,
        self::CIRCULAR_CANCELLED,
    ];

    public function getType(): string
    {
        return self::TYPE;
    }

    public function validate(): MessageAbstract
    {
        $this->ensureHasKey('assembly_id');
        $this->ensureIsNumeric('assembly_id');
        $this->ensureHasKey('change');
        if (!in_array($this->meta['change'], self::CHANGES, true)) {
            throw new InvalidArgumentException(sprintf("Unknown change '%s' in %s", (string) $this->meta['change'], self::TYPE));
        }

        return $this;
    }

    protected function renderText(): string
    {
        return $this->translator->trans('association_activity.resolution_' . $this->meta['change'], [
            '%id%' => (string) $this->meta['assembly_id'],
            '%resolution%' => (string) ($this->meta['resolution_id'] ?? ''),
        ]);
    }
}
