<?php declare(strict_types=1);

namespace App\Twig;

use Override;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class InfoPanelExtension extends AbstractExtension
{
    #[Override]
    public function getFunctions(): array
    {
        return [
            new TwigFunction('info_panel_hidden', [InfoPanelRuntime::class, 'isHidden']),
            new TwigFunction('info_panel_boxes', [InfoPanelRuntime::class, 'boxes']),
        ];
    }
}
