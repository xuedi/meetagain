<?php declare(strict_types=1);

namespace Tests\Unit\DataHotfix\Hotfixes;

use App\DataHotfix\Hotfixes\RemoveLegacyFooterTitles;
use App\Service\AppStateService;
use PHPUnit\Framework\TestCase;

class RemoveLegacyFooterTitlesTest extends TestCase
{
    public function testRemovesAllFourSingleLanguageTitles(): void
    {
        // Arrange
        $removed = [];
        $appState = $this->createStub(AppStateService::class);
        $appState
            ->method('remove')
            ->willReturnCallback(static function (string $key) use (&$removed): void {
                $removed[] = $key;
            });

        // Act
        new RemoveLegacyFooterTitles($appState)->execute();

        // Assert
        static::assertSame(['footer_col1_title', 'footer_col2_title', 'footer_col3_title', 'footer_col4_title'], $removed);
    }
}
