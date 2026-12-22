<?php declare(strict_types=1);

namespace App\Twig;

use Override;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class RestrictionExtension extends AbstractExtension
{
    #[Override]
    public function getFunctions(): array
    {
        return [
            new TwigFunction('is_restricted_here', [RestrictionRuntime::class, 'isRestrictedHere']),
            new TwigFunction('restriction_cases', [RestrictionRuntime::class, 'casesOf']),
        ];
    }
}
