<?php declare(strict_types=1);

namespace App\Service\Cms;

use App\Entity\BlockType\BlockType;
use App\Entity\BlockType\Text;
use App\Entity\Cms;
use App\Entity\CmsBlock;
use App\EntityActionDispatcher;
use App\Enum\CmsBlock\CmsBlockType;
use App\Enum\EntityAction;
use App\Exception\BlockValidationException;
use App\Repository\CmsBlockRepository;
use Doctrine\ORM\EntityManagerInterface;
use RuntimeException;

readonly class CmsBlockService
{
    public function __construct(
        private EntityManagerInterface $em,
        private CmsBlockRepository $blockRepo,
        private BlockHydrator $hydrator,
        private EntityActionDispatcher $entityActionDispatcher,
    ) {}

    public function findBlock(int $id): ?CmsBlock
    {
        return $this->blockRepo->find($id);
    }

    /**
     * @return array<CmsBlock>
     */
    public function getBlocks(int $pageId, string $locale): array
    {
        return $this->blockRepo->getBlocks($pageId, $locale);
    }

    /**
     * @return array<int, array<string, int>>
     */
    public function countPerPageAndLanguage(): array
    {
        return $this->blockRepo->countPerPageAndLanguage();
    }

    public function createBlock(Cms $page, string $locale, CmsBlockType $type, array $payload, bool $storedMarkup = false): CmsBlock
    {
        $blockObject = $this->hydrator->hydrate($type, $payload, storedMarkup: $storedMarkup);
        $this->assertAnchorFree($blockObject, (int) $page->getId(), $locale, null);

        $block = new CmsBlock();
        $block->setLanguage($locale);
        $block->setPriority(99999);
        $block->setType($blockObject::getType());
        $block->setJson($blockObject->toArray());

        $page->addBlock($block);
        $this->em->persist($block);
        $this->em->flush();

        $this->reorderBlocks($page->getId(), $locale);
        $this->entityActionDispatcher->dispatch(EntityAction::UpdateCmsBlock, (int) $page->getId());

        return $block;
    }

    public function updateBlock(CmsBlock $block, CmsBlockType $type, array $payload, bool $storedMarkup = false): CmsBlock
    {
        $pageId = $this->pageIdOf($block);

        $blockObject = $this->hydrator->hydrate($type, $payload, $block->getImage(), $storedMarkup);
        $this->assertAnchorFree($blockObject, $pageId, (string) $block->getLanguage(), $block);

        $block->setJson($blockObject->toArray());
        $this->em->persist($block);
        $this->em->flush();

        $this->entityActionDispatcher->dispatch(EntityAction::UpdateCmsBlock, $pageId);

        return $block;
    }

    public function deleteBlock(CmsBlock $block): void
    {
        $pageId = $this->pageIdOf($block);

        $this->em->remove($block);
        $this->em->flush();

        $this->entityActionDispatcher->dispatch(EntityAction::UpdateCmsBlock, $pageId);
    }

    public function moveBlockUp(CmsBlock $block): void
    {
        $this->adjustPriority($block, -1.5);
    }

    public function moveBlockDown(CmsBlock $block): void
    {
        $this->adjustPriority($block, 1.5);
    }

    private function adjustPriority(CmsBlock $block, float $offset): void
    {
        $pageId = $this->pageIdOf($block);

        $block->setPriority($block->getPriority() + $offset);
        $this->em->persist($block);
        $this->em->flush();

        $this->reorderBlocks($pageId, (string) $block->getLanguage());
        $this->entityActionDispatcher->dispatch(EntityAction::UpdateCmsBlock, $pageId);
    }

    private function assertAnchorFree(BlockType $blockObject, int $pageId, string $locale, ?CmsBlock $own): void
    {
        if (!$blockObject instanceof Text || $blockObject->anchor === '') {
            return;
        }

        foreach ($this->blockRepo->getBlocks($pageId, $locale) as $other) {
            if ($other === $own || $other->getType() !== CmsBlockType::Text) {
                continue;
            }
            if (($other->getJson()['anchor'] ?? '') === $blockObject->anchor) {
                throw new BlockValidationException([sprintf('The anchor "%s" is already used on this page', $blockObject->anchor)]);
            }
        }
    }

    private function pageIdOf(CmsBlock $block): int
    {
        $page = $block->getPage();
        if ($page === null) {
            throw new RuntimeException('Could not load the page owning this block');
        }

        return (int) $page->getId();
    }

    private function reorderBlocks(?int $pageId, string $locale): void
    {
        $blocks = $this->blockRepo->findBy(['page' => $pageId, 'language' => $locale], ['priority' => 'ASC']);

        $priority = 1;
        foreach ($blocks as $block) {
            $block->setPriority($priority);
            ++$priority;
            $this->em->persist($block);
        }
        $this->em->flush();
    }
}
