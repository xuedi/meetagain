<?php declare(strict_types=1);

namespace Plugin\Association\Activity\Messages;

use App\Activity\MessageAbstract;
use InvalidArgumentException;

class DemandChanged extends MessageAbstract
{
    public const string TYPE = 'association.demand_changed';

    public const string STARTED = 'started';
    public const string SUPPORTED = 'supported';
    public const string SUPPORT_WITHDRAWN = 'support_withdrawn';
    public const string SIGNATURES_RECORDED = 'signatures_recorded';
    public const string CONVENED = 'convened';
    public const string REFUSED = 'refused';
    public const string WITHDRAWN = 'withdrawn';

    private const array CHANGES = [
        self::STARTED,
        self::SUPPORTED,
        self::SUPPORT_WITHDRAWN,
        self::SIGNATURES_RECORDED,
        self::CONVENED,
        self::REFUSED,
        self::WITHDRAWN,
    ];

    public function getType(): string
    {
        return self::TYPE;
    }

    public function validate(): MessageAbstract
    {
        $this->ensureHasKey('demand_id');
        $this->ensureIsNumeric('demand_id');
        $this->ensureHasKey('supporters');
        $this->ensureIsNumeric('supporters');
        $this->ensureHasKey('change');
        if (!in_array($this->meta['change'], self::CHANGES, true)) {
            throw new InvalidArgumentException(sprintf("Unknown change '%s' in %s", (string) $this->meta['change'], self::TYPE));
        }

        return $this;
    }

    protected function renderText(): string
    {
        return $this->translator->trans('association_activity.demand_' . $this->meta['change'], [
            '%id%' => (string) $this->meta['demand_id'],
            '%count%' => (string) $this->meta['supporters'],
        ]);
    }
}
