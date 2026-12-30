<?php declare(strict_types=1);

namespace App\Twig;

use App\Item\Location\PickerInterface;
use Override;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class LocationPickerExtension extends AbstractExtension
{
    /**
     * @param iterable<PickerInterface> $pickers
     */
    public function __construct(
        #[AutowireIterator(PickerInterface::class)]
        private readonly iterable $pickers,
    ) {}

    #[Override]
    public function getFunctions(): array
    {
        return [
            new TwigFunction('location_picker', $this->render(...), ['is_safe' => ['html']]),
        ];
    }

    public function render(): ?string
    {
        foreach ($this->pickers as $picker) {
            $markup = $picker->render();
            if ($markup !== null) {
                return $markup;
            }
        }

        return null;
    }
}
