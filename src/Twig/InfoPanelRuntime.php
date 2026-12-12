<?php declare(strict_types=1);

namespace App\Twig;

use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Translation\MessageCatalogueInterface;
use Symfony\Component\Translation\TranslatorBagInterface;
use Twig\Extension\RuntimeExtensionInterface;

final readonly class InfoPanelRuntime implements RuntimeExtensionInterface
{
    private const string SOURCE_LOCALE = 'en';

    public function __construct(
        private Security $security,
        #[Autowire(service: 'translator')]
        private TranslatorBagInterface $translator,
    ) {}

    public function isHidden(string $key): bool
    {
        $user = $this->security->getUser();

        return $user instanceof User && $user->isInfoPanelHidden($key);
    }

    /** @return list<array{title: ?string, paragraphs: list<string>, items: list<string>}> */
    public function boxes(string $key): array
    {
        $catalogue = $this->translator->getCatalogue(self::SOURCE_LOCALE);
        $boxes = [];
        $number = 1;
        $box = $this->box($catalogue, $key . '_' . $number);
        while ($box !== null) {
            $boxes[] = $box;
            $number++;
            $box = $this->box($catalogue, $key . '_' . $number);
        }

        return $boxes;
    }

    /** @return array{title: ?string, paragraphs: list<string>, items: list<string>}|null */
    private function box(MessageCatalogueInterface $catalogue, string $prefix): ?array
    {
        $title = $catalogue->has($prefix . '_title') ? $prefix . '_title' : null;
        $paragraphs = $this->numberedKeys($catalogue, $prefix . '_p');
        $items = $this->numberedKeys($catalogue, $prefix . '_li');
        if ($title === null && $paragraphs === [] && $items === []) {
            return null;
        }

        return ['title' => $title, 'paragraphs' => $paragraphs, 'items' => $items];
    }

    /** @return list<string> */
    private function numberedKeys(MessageCatalogueInterface $catalogue, string $prefix): array
    {
        $keys = [];
        for ($number = 1; $catalogue->has($prefix . $number); $number++) {
            $keys[] = $prefix . $number;
        }

        return $keys;
    }
}
