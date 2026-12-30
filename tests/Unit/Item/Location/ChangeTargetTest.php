<?php declare(strict_types=1);

namespace Tests\Unit\Item\Location;

use App\Contribution\Registry;
use App\Entity\Location;
use App\Entity\User;
use App\EntityActionDispatcher;
use App\Enum\EntityAction;
use App\Filter\Admin\Location\AdminLocationListFilterService;
use App\Item\Location\ChangeTarget;
use App\Item\Location\ValueKeeper;
use App\Repository\LocationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Module\Geo\Contract\CityView;
use Module\Geo\Contract\DirectoryInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class ChangeTargetTest extends TestCase
{
    private const int HAMBURG = 9;

    /** @return iterable<string, array{string, string}> */
    public static function fieldProvider(): iterable
    {
        yield 'the name is written' => ['name', 'Cafe Nord'];
        yield 'the street is written' => ['street', 'Nordstrasse 9'];
        yield 'the city is written' => ['cityId', '9'];
        yield 'the postcode is written' => ['postcode', '20095'];
        yield 'the description is written' => ['description', 'Upstairs room'];
    }

    #[DataProvider('fieldProvider')]
    public function testApplyWritesOneFieldOntoTheVenue(string $field, string $value): void
    {
        // Arrange
        $location = $this->location();
        $target = $this->makeTarget($location);

        // Act
        $target->apply(7, $field, $value);

        // Assert
        self::assertSame($value, $this->fieldValue($location, $field));
    }

    /**
     * @return iterable<string, array{string, string, string|null}>
     */
    public static function provideCities(): iterable
    {
        yield 'a city of the directory' => ['cityId', '9', null];
        yield 'a city the directory does not know' => ['cityId', '99', 'location.validator_city_unknown'];
        yield 'no city' => ['cityId', '', 'location.validator_blank'];
        yield 'an older proposal naming a known city' => ['city', 'Hamburg', null];
        yield 'an older proposal naming an unknown city' => ['city', 'Atlantis', 'location.validator_city_unknown'];
    }

    #[DataProvider('provideCities')]
    public function testOnlyACityOfTheDirectoryIsAccepted(string $field, string $value, ?string $expected): void
    {
        // Act
        $error = $this->makeTarget($this->location())->validate(7, $field, $value);

        // Assert
        self::assertSame($expected, $error);
    }

    public function testAnOlderProposalWritesTheCityItsTextNames(): void
    {
        // Arrange
        $location = $this->location();

        // Act
        $this->makeTarget($location)->apply(7, 'city', 'Hamburg');

        // Assert
        self::assertSame(self::HAMBURG, $location->getCityId());
    }

    public function testACityIsShownByItsLabel(): void
    {
        // Arrange
        $target = $this->makeTarget($this->location());

        // Act
        $shown = [$target->formatValue('cityId', '9'), $target->formatValue('cityId', null), $target->formatValue('city', 'Atlantis')];

        // Assert
        self::assertSame(['Hamburg, Germany', '', 'Atlantis'], $shown);
        self::assertSame('admin_location.form_label_city', $target->getFieldLabel('cityId'));
    }

    public function testApplyDispatchesTheUpdateAction(): void
    {
        // Arrange
        $dispatcher = $this->createMock(EntityActionDispatcher::class);
        $dispatcher->expects(self::once())->method('dispatch')->with(EntityAction::UpdateLocation, 7);
        $target = $this->makeTarget($this->location(), dispatcher: $dispatcher);

        // Act
        $target->apply(7, 'name', 'Cafe Nord');
    }

    public function testAnEmptyCoordinateIsStoredAsNull(): void
    {
        // Arrange
        $location = $this->location();
        $target = $this->makeTarget($location);

        // Act
        $target->apply(7, 'longitude', '');

        // Assert
        self::assertNull($location->getLongitude());
    }

    public function testADeletedVenueFailsValidationInsteadOfBeingWritten(): void
    {
        // Arrange
        $target = $this->makeTarget(null);

        // Act
        $error = $target->validate(7, 'name', 'Cafe Nord');

        // Assert
        self::assertSame('location.validator_gone', $error);
        self::assertNull($target->getTargetLabel(7));
        self::assertNull($target->getTargetUrl(7));
    }

    public function testAVenueOutsideTheVisibleScopeIsTreatedAsGone(): void
    {
        // Arrange
        $target = $this->makeTarget($this->location(), accessible: false);

        // Act
        $error = $target->validate(7, 'name', 'Cafe Nord');

        // Assert
        self::assertSame('location.validator_gone', $error);
    }

    public function testARequiredFieldCannotBeEmptied(): void
    {
        // Arrange
        $target = $this->makeTarget($this->location());

        // Act
        $error = $target->validate(7, 'name', '   ');

        // Assert
        self::assertSame('location.validator_blank', $error);
    }

    public function testAFieldThatIsNotPartOfAVenueIsRejected(): void
    {
        // Arrange
        $target = $this->makeTarget($this->location());

        // Act
        $error = $target->validate(7, 'capacity', '30');

        // Assert
        self::assertSame('location.validator_unknown_field', $error);
    }

    public function testReviewNeedsTheVenueCreatePermission(): void
    {
        // Arrange
        $target = $this->makeTarget($this->location(), granted: false);

        // Act & Assert
        self::assertFalse($target->canReview(5, 7));
    }

    public function testAMemberMayProposeOnAVenueTheMemberVenueRuleAllows(): void
    {
        // Arrange
        $target = $this->makeTarget($this->location(), mayTouch: true);

        // Act & Assert
        self::assertTrue($target->canPropose(5, 7));
    }

    public function testAVenueTheMemberVenueRuleRejectsCannotBeProposedOn(): void
    {
        // Arrange
        $target = $this->makeTarget($this->location(), mayTouch: false);

        // Act & Assert
        self::assertFalse($target->canPropose(5, 7));
    }

    public function testProposingNeedsAnAuthenticatedMember(): void
    {
        // Arrange
        $target = $this->makeTarget($this->location(), granted: false, mayTouch: true);

        // Act & Assert
        self::assertFalse($target->canPropose(5, 7));
    }

    private function makeTarget(
        ?Location $location,
        bool $accessible = true,
        bool $granted = true,
        ?EntityActionDispatcher $dispatcher = null,
        bool $mayTouch = true,
    ): ChangeTarget {
        $repo = $this->createStub(LocationRepository::class);
        $repo->method('find')->willReturn($location);

        $filterService = $this->createStub(AdminLocationListFilterService::class);
        $filterService->method('isLocationAccessible')->willReturn($accessible);

        $contributions = $this->createStub(Registry::class);
        $contributions->method('mayTouch')->willReturn($mayTouch);

        $security = $this->createStub(Security::class);
        $security->method('isGranted')->willReturn($granted);

        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('find')->willReturn(new User());

        return new ChangeTarget(
            $em,
            $repo,
            $filterService,
            $contributions,
            $dispatcher ?? $this->createStub(EntityActionDispatcher::class),
            $security,
            $this->createStub(RouterInterface::class),
            $translator,
            new ValueKeeper([]),
            $this->directory(),
        );
    }

    private function directory(): DirectoryInterface
    {
        $hamburg = new CityView(self::HAMBURG, 2911298, 'hamburg', 'DE', 'Hamburg', 'Germany', 53.55, 9.99, 'Europe/Berlin', 1739117);
        $directory = $this->createStub(DirectoryInterface::class);
        $directory->method('hasCities')->willReturn(true);
        $directory->method('findCity')->willReturnCallback(static fn(int $id): ?CityView => $id === self::HAMBURG ? $hamburg : null);
        $directory->method('findCityNamed')->willReturnCallback(static fn(string $name): ?CityView => $name === 'Hamburg' ? $hamburg : null);

        return $directory;
    }

    private function location(): Location
    {
        $location = new Location();
        $location->setName('Cafe Central');
        $location->setDescription('Corner table');
        $location->setStreet('Hauptstrasse 1');
        $location->setCityId(1);
        $location->setPostcode('10115');
        $location->setLongitude('13.4');

        return $location;
    }

    private function fieldValue(Location $location, string $field): ?string
    {
        return match ($field) {
            'name' => $location->getName(),
            'description' => $location->getDescription(),
            'street' => $location->getStreet(),
            'cityId' => (string) $location->getCityId(),
            'postcode' => $location->getPostcode(),
            default => null,
        };
    }
}
