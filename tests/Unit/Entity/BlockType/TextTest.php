<?php declare(strict_types=1);

namespace Tests\Unit\Entity\BlockType;

use App\Entity\BlockType\Headline;
use App\Entity\BlockType\Text;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TextTest extends TestCase
{
    public function testASlugAnchorIsKept(): void
    {
        // Arrange
        $json = ['title' => 'Withdrawal', 'content' => '<p>x</p>', 'anchor' => 'withdrawal-notice'];

        // Act
        $block = Text::fromJson($json);

        // Assert
        static::assertSame('withdrawal-notice', $block->anchor);
        static::assertSame('withdrawal-notice', $block->toArray()['anchor']);
    }

    #[DataProvider('invalidAnchors')]
    public function testAnAnchorThatIsNoSlugIsDropped(string $anchor): void
    {
        // Arrange
        $json = ['title' => '', 'content' => '<p>x</p>', 'anchor' => $anchor];

        // Act
        $block = Text::fromJson($json);

        // Assert
        static::assertSame('', $block->anchor);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidAnchors(): iterable
    {
        yield 'quote breaks the attribute' => ['a" onmouseover="alert(1)'];
        yield 'uppercase' => ['Withdrawal'];
        yield 'space' => ['with drawal'];
        yield 'leading dash' => ['-withdrawal'];
        yield 'hash' => ['#withdrawal'];
    }

    public function testAnchorsFallBackToTheTitleSlugAndNumberRepeats(): void
    {
        // Arrange
        $blocks = [
            Text::fromJson(['title' => 'Payment terms', 'content' => '']),
            Headline::fromJson(['title' => 'Not a text block']),
            Text::fromJson(['title' => 'Payment Terms', 'content' => '']),
            Text::fromJson(['title' => '', 'content' => '']),
            Text::fromJson(['title' => 'Anything', 'content' => '', 'anchor' => 'withdrawal']),
            Text::fromJson(['title' => 'Withdrawal', 'content' => '']),
        ];

        // Act
        $anchors = Text::anchorsFor($blocks);

        // Assert
        static::assertSame(
            [
                0 => 'payment-terms',
                2 => 'payment-terms-2',
                4 => 'withdrawal',
                5 => 'withdrawal-2',
            ],
            $anchors,
        );
    }
}
