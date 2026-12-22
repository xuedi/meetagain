<?php declare(strict_types=1);

namespace Module\Acknowledgement\Internal\Activity;

use App\Activity\MessageAbstract;

class Approved extends MessageAbstract
{
    public const string TYPE = 'core.page_version_approved';

    public function getType(): string
    {
        return self::TYPE;
    }

    public function validate(): MessageAbstract
    {
        $this->ensureHasKey('page_title');
        $this->ensureHasKey('version');

        return $this;
    }

    protected function renderText(): string
    {
        return $this->translator->trans('profile_social.activity_page_version_approved', [
            '%page%' => $this->meta['page_title'],
            '%version%' => $this->meta['version'],
        ]);
    }
}
