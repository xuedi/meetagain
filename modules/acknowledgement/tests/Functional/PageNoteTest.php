<?php declare(strict_types=1);

namespace Module\Acknowledgement\Tests\Functional;

use Module\Acknowledgement\Internal\PageNote;
use Module\Acknowledgement\Tests\Stub\PageSource;

final class PageNoteTest extends PageVersionTestCase
{
    public function testAPageNobodyWatchesOrLockedSaysNothing(): void
    {
        // Arrange
        $this->service(PageSource::class)->publish(['en' => ['One']]);
        $unwatched = $this->note('en');
        $this->watched();

        // Act
        $unlocked = $this->note('en');

        // Assert
        self::assertNull($unwatched);
        self::assertNull($unlocked);
    }

    public function testEachLocaleNamesTheVersionThatIntroducedItsText(): void
    {
        // Arrange
        $this->service(PageSource::class)->publish(['en' => ['One'], 'de' => ['Eins']]);
        $page = $this->watched();
        $this->approve($page, ['en' => ['One'], 'de' => ['Eins']]);
        $this->approve($page, ['en' => ['One'], 'de' => ['Zwei']]);

        // Act
        $english = $this->note('en');
        $german = $this->note('de');

        // Assert
        self::assertStringContainsString('data-page-version="1"', (string) $english);
        self::assertStringContainsString('data-page-version="2"', (string) $german);
        self::assertNull($this->note('fr'));
    }

    public function testAnUnlockedEditHidesTheLineUntilTheNextVersion(): void
    {
        // Arrange
        $this->service(PageSource::class)->publish(['en' => ['One']]);
        $page = $this->watched();
        $this->approve($page, ['en' => ['One']]);
        $this->service(PageSource::class)->publish(['en' => ['Two']]);

        // Act
        $edited = $this->note('en');
        $this->approve($page, ['en' => ['Two']]);

        // Assert
        self::assertNull($edited);
        self::assertStringContainsString('data-page-version="2"', (string) $this->note('en'));
    }

    private function note(string $locale): ?string
    {
        return $this->service(PageNote::class)->getNoteHtml(PageSource::PAGE, $locale);
    }
}
