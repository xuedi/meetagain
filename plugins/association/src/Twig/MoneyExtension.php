<?php declare(strict_types=1);

namespace Plugin\Association\Twig;

use Override;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

final class MoneyExtension extends AbstractExtension
{
    #[Override]
    public function getFilters(): array
    {
        return [
            new TwigFilter('association_money', [MoneyRuntime::class, 'format']),
        ];
    }
}
