<?php declare(strict_types=1);

namespace Plugin\Association\Activity\Messages;

use App\Activity\MessageAbstract;
use InvalidArgumentException;

class AssemblyChanged extends MessageAbstract
{
    public const string TYPE = 'association.assembly_changed';

    public const string CREATED = 'created';
    public const string UPDATED = 'updated';
    public const string DELETED = 'deleted';
    public const string CONVENED = 'convened';
    public const string INVITED = 'invited';
    public const string POSTED = 'posted';
    public const string HANDED_OVER = 'handed_over';
    public const string CANCELLED = 'cancelled';

    private const array CHANGES = [
        self::CREATED,
        self::UPDATED,
        self::DELETED,
        self::CONVENED,
        self::INVITED,
        self::POSTED,
        self::HANDED_OVER,
        self::CANCELLED,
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
        return $this->translator->trans('association_activity.assembly_' . $this->meta['change'], ['%id%' => (string) $this->meta['assembly_id']]);
    }
}
