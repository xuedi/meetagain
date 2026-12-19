<?php declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Cms;
use App\Entity\CmsMenuLocation;
use App\Enum\MenuLocation;
use PHPUnit\Framework\TestCase;

class CmsTest extends TestCase
{
    public function testAddMenuLocationAddsLocation(): void
    {
        // Arrange
        $cms = new Cms();
        $menuLocation = new CmsMenuLocation();
        $menuLocation->setLocation(MenuLocation::TopBar);

        // Act
        $cms->addMenuLocation($menuLocation);

        // Assert
        static::assertCount(1, $cms->getMenuLocations());
        static::assertTrue($cms->getMenuLocations()->contains($menuLocation));
    }

    public function testAddMenuLocationSetsCmsReference(): void
    {
        // Arrange
        $cms = new Cms();
        $menuLocation = new CmsMenuLocation();
        $menuLocation->setLocation(MenuLocation::TopBar);

        // Act
        $cms->addMenuLocation($menuLocation);

        // Assert
        static::assertSame($cms, $menuLocation->getCms());
    }

    public function testAddMenuLocationPreventsDuplicates(): void
    {
        // Arrange
        $cms = new Cms();
        $menuLocation = new CmsMenuLocation();
        $menuLocation->setLocation(MenuLocation::TopBar);

        // Act
        $cms->addMenuLocation($menuLocation);
        $cms->addMenuLocation($menuLocation);

        // Assert
        static::assertCount(1, $cms->getMenuLocations());
    }

    public function testRemoveMenuLocationRemovesLocation(): void
    {
        // Arrange
        $cms = new Cms();
        $menuLocation = new CmsMenuLocation();
        $menuLocation->setLocation(MenuLocation::TopBar);
        $cms->addMenuLocation($menuLocation);

        // Act
        $cms->removeMenuLocation($menuLocation);

        // Assert
        static::assertCount(0, $cms->getMenuLocations());
        static::assertFalse($cms->getMenuLocations()->contains($menuLocation));
    }

    public function testRemoveMenuLocationClearsCmsReference(): void
    {
        // Arrange
        $cms = new Cms();
        $menuLocation = new CmsMenuLocation();
        $menuLocation->setLocation(MenuLocation::TopBar);
        $cms->addMenuLocation($menuLocation);

        // Act
        $cms->removeMenuLocation($menuLocation);

        // Assert
        static::assertNull($menuLocation->getCms());
    }

    public function testGetMenuLocationsReturnsEmptyCollectionByDefault(): void
    {
        // Arrange
        $cms = new Cms();

        // Act
        $locations = $cms->getMenuLocations();

        // Assert
        static::assertCount(0, $locations);
    }

    public function testSetPageTitleAddsUpdatesAndRemovesPerLocale(): void
    {
        // Arrange
        $cms = new Cms();

        // Act
        $cms->setPageTitle('en', 'Terms');
        $cms->setPageTitle('de', 'AGB');
        $cms->setPageTitle('en', 'Terms of use');
        $cms->setPageTitle('de', null);

        // Assert
        static::assertSame('Terms of use', $cms->getPageTitle('en'));
        static::assertNull($cms->getPageTitle('de'));
        static::assertCount(1, $cms->getTitles());
    }

    public function testSetLinkNameTreatsAnEmptyStringAsRemoval(): void
    {
        // Arrange
        $cms = new Cms();
        $cms->setLinkName('en', 'Terms');

        // Act
        $cms->setLinkName('en', '');

        // Assert
        static::assertNull($cms->getLinkName('en'));
        static::assertCount(0, $cms->getLinkNames());
    }

    public function testSetMenuLocationsKeepsSharedEntriesAndReplacesTheRest(): void
    {
        // Arrange
        $cms = new Cms();
        $cms->setMenuLocations([MenuLocation::TopBar, MenuLocation::BottomCol1]);
        $kept = $cms->getMenuLocations()->first();

        // Act
        $cms->setMenuLocations([MenuLocation::TopBar, MenuLocation::BottomCol3, MenuLocation::BottomCol3]);

        // Assert
        $locations = [];
        foreach ($cms->getMenuLocations() as $menuLocation) {
            $locations[] = $menuLocation->getLocation();
        }
        static::assertSame([MenuLocation::TopBar, MenuLocation::BottomCol3], array_values($locations));
        static::assertTrue($cms->getMenuLocations()->contains($kept));
    }
}
