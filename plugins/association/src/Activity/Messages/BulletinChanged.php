<?php declare(strict_types=1);

namespace Plugin\Association\Activity\Messages;

use App\Activity\MessageAbstract;
use InvalidArgumentException;

class BulletinChanged extends MessageAbstract
{
    public const string TYPE = 'association.bulletin_changed';

    public const string PUBLISHED = 'published';
    public const string UPDATED = 'updated';
    public const string DELETED = 'deleted';

    private const array CHANGES = [
        self::PUBLISHED,
        self::UPDATED,
        self::DELETED,
    ];

    public function getType(): string
    {
        return self::TYPE;
    }

    public function validate(): MessageAbstract
    {
        $this->ensureHasKey('bulletin_id');
        $this->ensureIsNumeric('bulletin_id');
        $this->ensureHasKey('change');
        if (!in_array($this->meta['change'], self::CHANGES, true)) {
            throw new InvalidArgumentException(sprintf("Unknown change '%s' in %s", (string) $this->meta['change'], self::TYPE));
        }

        return $this;
    }

    protected function renderText(): string
    {
        return $this->translator->trans('association_activity.bulletin_' . $this->meta['change'], ['%id%' => (string) $this->meta['bulletin_id']]);
    }
}
