<?php declare(strict_types=1);

namespace App\Service\Cms;

use App\Entity\BlockType\BlockType;
use App\Entity\BlockType\EventTeaser;
use App\Entity\BlockType\FactsRow;
use App\Entity\BlockType\Gallery;
use App\Entity\BlockType\Headline;
use App\Entity\BlockType\Hero;
use App\Entity\BlockType\Text;
use App\Entity\BlockType\TextMap;
use App\Entity\BlockType\TrioCards;
use App\Entity\Cms;
use App\Entity\CmsBlock;
use App\Enum\CmsBlock\CmsBlockType;
use App\Repository\CmsRepository;
use App\Repository\ImageRepository;
use Module\Acknowledgement\Contract\BlockContent;
use Module\Acknowledgement\Contract\LocaleContent;
use Module\Acknowledgement\Contract\PageContent;
use Module\Acknowledgement\Contract\PageReference;
use Module\Acknowledgement\Contract\PageSourceInterface;
use Override;

final readonly class PageSource implements PageSourceInterface
{
    private const string PARAGRAPH_ENDS = '~</(?:p|h[1-6]|li|ul|ol|blockquote|pre|tr|table|div)>~i';

    public function __construct(
        private CmsRepository $pages,
        private ImageRepository $images,
        private CmsService $cmsService,
    ) {}

    #[Override]
    public function pages(): array
    {
        return array_values(array_map($this->reference(...), $this->pages->findAll()));
    }

    #[Override]
    public function find(int $pageId): ?PageReference
    {
        $page = $this->pages->find($pageId);

        return $page === null ? null : $this->reference($page);
    }

    #[Override]
    public function content(int $pageId): ?PageContent
    {
        $page = $this->pages->find($pageId);
        if ($page === null) {
            return null;
        }

        $blocks = [];
        foreach ($this->orderedBlocks($page) as $block) {
            $blocks[(string) $block->getLanguage()][] = $this->blockContent($block);
        }
        $titles = $this->titles($page);

        $locales = [];
        foreach (array_keys([...$titles, ...$blocks]) as $locale) {
            $locales[$locale] = new LocaleContent($titles[$locale] ?? '', $blocks[$locale] ?? []);
        }
        ksort($locales);

        return new PageContent($locales);
    }

    #[Override]
    public function render(string $locale, array $blocks): string
    {
        $blockObjects = [];
        foreach ($blocks as $block) {
            $type = $this->typeNamed($block->type);
            if ($type === null) {
                continue;
            }
            $imageId = $type->getCapabilities()->supportsImage() ? $block->payload['image'] ?? null : null;
            $image = is_int($imageId) ? $this->images->find($imageId) : null;
            $blockObjects[] = $type->getBlockClass()::fromJson($block->payload, $image);
        }

        return $this->cmsService->renderBlocks($blockObjects);
    }

    private function reference(Cms $page): PageReference
    {
        return new PageReference((int) $page->getId(), (string) $page->getSlug(), $this->titles($page), $page->isPublished() === true);
    }

    /**
     * @return array<string, string>
     */
    private function titles(Cms $page): array
    {
        $titles = [];
        foreach ($page->getTitles() as $title) {
            $titles[(string) $title->getLanguage()] = (string) $title->getTitle();
        }

        return $titles;
    }

    /**
     * @return list<CmsBlock>
     */
    private function orderedBlocks(Cms $page): array
    {
        $blocks = array_values($page->getBlocks()->toArray());
        usort($blocks, static fn(CmsBlock $a, CmsBlock $b): int => [$a->getPriority(), $a->getId()] <=> [$b->getPriority(), $b->getId()]);

        return $blocks;
    }

    private function blockContent(CmsBlock $block): BlockContent
    {
        $type = $block->getType() ?? CmsBlockType::Text;
        $payload = $block->getJson();
        if ($type->getCapabilities()->supportsImage()) {
            $payload['image'] = $block->getImage()?->getId();
        }

        return new BlockContent($type->name, $payload, $this->plainText($block->getBlockObject()));
    }

    private function typeNamed(string $name): ?CmsBlockType
    {
        foreach (CmsBlockType::cases() as $type) {
            if ($type->name === $name) {
                return $type;
            }
        }

        return null;
    }

    private function plainText(BlockType $block): string
    {
        $parts = match (true) {
            $block instanceof Headline, $block instanceof Gallery => [$block->title],
            $block instanceof Text => [$block->title, $this->strip($block->content)],
            $block instanceof TextMap => [$block->title, $this->strip($block->content), $block->markerLabel],
            $block instanceof Hero => [$block->headline, $block->subHeadline, $block->text, $block->buttonText],
            $block instanceof EventTeaser => [$block->headline, $block->text],
            $block instanceof FactsRow => [$block->headline, ...array_column($block->facts, 'label')],
            $block instanceof TrioCards => $this->cardTexts($block),
            default => [],
        };

        $paragraphs = [];
        foreach ($parts as $part) {
            $text = trim(str_replace("\r\n", "\n", $part));
            if ($text !== '') {
                $paragraphs[] = $text;
            }
        }

        return implode("\n\n", $paragraphs);
    }

    /**
     * @return list<string>
     */
    private function cardTexts(TrioCards $block): array
    {
        $parts = [$block->headline];
        foreach ($block->cards as $card) {
            $parts[] = $card['subHeadline'];
            $parts[] = $card['text'];
            $parts[] = $card['buttonText'];
        }

        return $parts;
    }

    private function strip(string $html): string
    {
        $flat = (string) preg_replace('/\s+/u', ' ', $html);
        $broken = (string) preg_replace('~<br\s*/?>~i', "\n", $flat);
        $marked = (string) preg_replace(self::PARAGRAPH_ENDS, "\n\n", $broken);
        $text = html_entity_decode(strip_tags($marked), ENT_QUOTES | ENT_HTML5);
        $trimmed = (string) preg_replace('/ *\n */', "\n", $text);

        return trim((string) preg_replace('/\n{3,}/', "\n\n", $trimmed));
    }
}
