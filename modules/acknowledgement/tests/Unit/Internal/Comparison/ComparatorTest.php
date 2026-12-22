<?php declare(strict_types=1);

namespace Module\Acknowledgement\Tests\Unit\Internal\Comparison;

use Module\Acknowledgement\Contract\BlockContent;
use Module\Acknowledgement\Contract\LocaleContent;
use Module\Acknowledgement\Contract\PageContent;
use Module\Acknowledgement\Internal\Checksums;
use Module\Acknowledgement\Internal\Comparison\Alignment;
use Module\Acknowledgement\Internal\Comparison\BlockDiff;
use Module\Acknowledgement\Internal\Comparison\Change;
use Module\Acknowledgement\Internal\Comparison\Comparator;
use PHPUnit\Framework\TestCase;

final class ComparatorTest extends TestCase
{
    public function testOnlyTheEditedParagraphOfAChangedBlockIsMarked(): void
    {
        // Arrange
        $before = new LocaleContent('Rules', [$this->text("One\n\nTwo\n\nThree")]);
        $after = new LocaleContent('Rules', [$this->text("One\n\nTwo changed\n\nThree")]);

        // Act
        $diff = $this->comparator()->compareLocale($before, $after);

        // Assert
        self::assertSame(Change::Changed, $diff->blocks[0]->change);
        self::assertSame([false, true, false], array_column($diff->blocks[0]->paragraphs, 'changed'));
    }

    public function testABlockInsertedOnTopIsTheOnlyChange(): void
    {
        // Arrange
        $before = new LocaleContent('Rules', [$this->text('A'), $this->text('B')]);
        $after = new LocaleContent('Rules', [$this->text('New'), $this->text('A'), $this->text('B')]);

        // Act
        $diff = $this->comparator()->compareLocale($before, $after);

        // Assert
        self::assertSame([Change::Added, Change::Unchanged, Change::Unchanged], $this->changes($diff->blocks));
        self::assertSame(Change::Changed, $diff->change);
    }

    public function testABlockOfAnotherTypeReplacesRatherThanChanges(): void
    {
        // Arrange
        $before = new LocaleContent('Rules', [$this->text('A')]);
        $after = new LocaleContent('Rules', [new BlockContent('Headline', ['title' => 'A'], 'A')]);

        // Act
        $diff = $this->comparator()->compareLocale($before, $after);

        // Assert
        self::assertSame([Change::Removed, Change::Added], $this->changes($diff->blocks));
    }

    public function testAChangeOutsideTheTextIsAChangedBlockWithTheSameText(): void
    {
        // Arrange
        $before = new LocaleContent('Rules', [new BlockContent('Text', ['content' => '<a href="/a">A</a>'], 'A')]);
        $after = new LocaleContent('Rules', [new BlockContent('Text', ['content' => '<a href="/b">A</a>'], 'A')]);

        // Act
        $diff = $this->comparator()->compareLocale($before, $after);

        // Assert
        self::assertSame(Change::Changed, $diff->blocks[0]->change);
        self::assertTrue($diff->blocks[0]->isTextTheSame());
    }

    public function testEveryLocaleOfEitherSideIsCompared(): void
    {
        // Arrange
        $same = new LocaleContent('Rules', [$this->text('A')]);
        $before = new PageContent(['fr' => $same, 'en' => $same]);
        $after = new PageContent(['en' => $same, 'de' => $same]);

        // Act
        $diffs = $this->comparator()->compare($before, $after);

        // Assert
        self::assertSame(['de', 'en', 'fr'], array_keys($diffs));
        self::assertSame(Change::Added, $diffs['de']->change);
        self::assertSame(Change::Unchanged, $diffs['en']->change);
        self::assertSame(Change::Removed, $diffs['fr']->change);
    }

    private function comparator(): Comparator
    {
        return new Comparator(new Checksums(), new Alignment());
    }

    private function text(string $text): BlockContent
    {
        return new BlockContent('Text', ['content' => $text], $text);
    }

    /**
     * @param list<BlockDiff> $blocks
     * @return list<Change>
     */
    private function changes(array $blocks): array
    {
        return array_map(static fn(BlockDiff $block): Change => $block->change, $blocks);
    }
}
