<?php declare(strict_types=1);

namespace Tests\Unit\Entity;

use App\Entity\User;
use PHPUnit\Framework\TestCase;

class UserTest extends TestCase
{
    public function testHidingAndShowingAnInfoPanel(): void
    {
        // Arrange
        $subject = new User();

        // Act
        $subject->setInfoPanelHidden('page.info', true);
        $subject->setInfoPanelHidden('page.info', true);
        $subject->setInfoPanelHidden('page.other', true);
        $subject->setInfoPanelHidden('page.info', false);

        // Assert
        static::assertSame(['page.other'], $subject->getHiddenInfoPanels());
    }

    public function testShowingTheLastHiddenPanelEmptiesTheList(): void
    {
        // Arrange
        $subject = new User()->setInfoPanelHidden('page.info', true);

        // Act
        $subject->setInfoPanelHidden('page.info', false);

        // Assert
        static::assertSame([], $subject->getHiddenInfoPanels());
        static::assertFalse($subject->isInfoPanelHidden('page.info'));
    }

    public function testHiddenPanelsAreCapped(): void
    {
        // Arrange
        $subject = new User();

        // Act
        for ($i = 0; $i <= User::HIDDEN_INFO_PANELS_MAX; $i++) {
            $subject->setInfoPanelHidden('page.info_' . $i, true);
        }

        // Assert
        static::assertCount(User::HIDDEN_INFO_PANELS_MAX, $subject->getHiddenInfoPanels());
        static::assertFalse($subject->isInfoPanelHidden('page.info_' . User::HIDDEN_INFO_PANELS_MAX));
    }

    public function testClearingShowsEveryPanelAgain(): void
    {
        // Arrange
        $subject = new User()->setInfoPanelHidden('page.info', true);

        // Act
        $subject->clearHiddenInfoPanels();

        // Assert
        static::assertSame([], $subject->getHiddenInfoPanels());
    }
}
