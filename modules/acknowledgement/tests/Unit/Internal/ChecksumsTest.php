<?php declare(strict_types=1);

namespace Module\Acknowledgement\Tests\Unit\Internal;

use Module\Acknowledgement\Contract\BlockContent;
use Module\Acknowledgement\Contract\LocaleContent;
use Module\Acknowledgement\Contract\PageContent;
use Module\Acknowledgement\Internal\Checksums;
use PHPUnit\Framework\TestCase;

final class ChecksumsTest extends TestCase
{
    public function testAnotherKeyOrderInAPayloadChangesNothing(): void
    {
        // Arrange
        $checksums = new Checksums();
        $stored = new BlockContent('Text', ['title' => 'A', 'nested' => ['x' => 1, 'y' => 2]], 'A');
        $reordered = new BlockContent('Text', ['nested' => ['y' => 2, 'x' => 1], 'title' => 'A'], 'A');

        // Act & Assert
        self::assertSame($checksums->ofBlock(0, $stored), $checksums->ofBlock(0, $reordered));
    }

    public function testAnEmptyFieldEqualsAMissingOne(): void
    {
        // Arrange
        $checksums = new Checksums();
        $older = new BlockContent('Text', ['content' => 'A'], 'A');
        $resaved = new BlockContent('Text', ['content' => 'A', 'imageRight' => false, 'image' => null, 'anchor' => ''], 'A');
        $moved = new BlockContent('Text', ['content' => 'A', 'imageRight' => true], 'A');

        // Act & Assert
        self::assertSame($checksums->ofBlock(0, $older), $checksums->ofBlock(0, $resaved));
        self::assertNotSame($checksums->ofBlock(0, $older), $checksums->ofBlock(0, $moved));
    }

    public function testTheOrderOfAListIsContent(): void
    {
        // Arrange
        $checksums = new Checksums();

        // Act & Assert
        self::assertNotSame(
            $checksums->ofBlock(0, new BlockContent('FactsRow', ['facts' => ['a', 'b']], '')),
            $checksums->ofBlock(0, new BlockContent('FactsRow', ['facts' => ['b', 'a']], '')),
        );
    }

    public function testATextChangeChangesItsBlockItsLocaleAndThePage(): void
    {
        // Arrange
        $checksums = new Checksums();
        $before = $this->page('old');
        $after = $this->page('new');

        // Act & Assert
        self::assertNotSame($checksums->ofBlock(0, $before->locales['en']->blocks[0]), $checksums->ofBlock(0, $after->locales['en']->blocks[0]));
        self::assertNotSame($checksums->ofLocale($before->locales['en']), $checksums->ofLocale($after->locales['en']));
        self::assertSame($checksums->ofLocale($before->locales['de']), $checksums->ofLocale($after->locales['de']));
        self::assertNotSame($checksums->ofPage($before), $checksums->ofPage($after));
    }

    public function testATitleChangeChangesTheLocale(): void
    {
        // Arrange
        $checksums = new Checksums();

        // Act & Assert
        self::assertNotSame($checksums->ofLocale(new LocaleContent('Terms', [])), $checksums->ofLocale(new LocaleContent('Rules', [])));
    }

    public function testTheSameBlockElsewhereDiffersOnlyInItsPositionedChecksum(): void
    {
        // Arrange
        $checksums = new Checksums();
        $block = new BlockContent('Text', ['content' => 'A'], 'A');

        // Act & Assert
        self::assertNotSame($checksums->ofBlock(0, $block), $checksums->ofBlock(1, $block));
    }

    private function page(string $text): PageContent
    {
        return new PageContent([
            'de' => new LocaleContent('Regeln', [new BlockContent('Text', ['content' => 'gleich'], 'gleich')]),
            'en' => new LocaleContent('Rules', [new BlockContent('Text', ['content' => $text], $text)]),
        ]);
    }
}
