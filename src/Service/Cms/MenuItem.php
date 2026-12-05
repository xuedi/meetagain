<?php declare(strict_types=1);

namespace App\Service\Cms;

use App\Entity\Cms;

readonly class MenuItem
{
    public function __construct(
        public string $slug,
        public string $name,
        public float $priority,
    ) {}

    public static function fromCms(Cms $cms, string $locale): self
    {
        $slug = '/' . $locale . '/' . $cms->getSlug();
        $name = $cms->getLinkName($locale) ?? $cms->getSlug() ?? '';

        return new self(slug: $slug, name: $name, priority: 0.0);
    }
}
