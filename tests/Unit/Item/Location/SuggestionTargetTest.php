<?php declare(strict_types=1);

namespace Tests\Unit\Item\Location;

use App\Contribution\ScopeFilterService;
use App\Entity\Location;
use App\Entity\User;
use App\EntityActionDispatcher;
use App\Enum\EntityAction;
use App\Filter\Admin\Location\AdminLocationListFilterService;
use App\Filter\Location\LocationFilterResult;
use App\Item\Location\SuggestionTarget;
use App\Repository\LocationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Module\Geo\Contract\CityView;
use Module\Geo\Contract\DirectoryInterface;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Contracts\Translation\TranslatorInterface;

class SuggestionTargetTest extends TestCase
{
    private const int HAMBURG = 9;

    public function testAPayloadRoundTripsThroughADraft(): void
    {
        // Arrange
        $target = $this->makeTarget();
        $payload = [
            'name' => 'Cafe Central',
            'description' => 'Corner table',
            'street' => 'Hauptstrasse 1',
            'postcode' => '10115',
            'longitude' => '13.4',
            'latitude' => '52.5',
            'city_id' => 7,
        ];

        // Act
        $draft = $target->fromPayload($payload);

        // Assert
        self::assertSame($payload, $target->toPayload($draft));
    }

    public function testAnOlderPayloadIsMatchedByTheNameOfItsCity(): void
    {
        // Arrange
        $target = $this->makeTarget();

        // Act
        $draft = $target->fromPayload(['name' => 'Cafe Nord', 'postcode' => '20095', 'city' => 'Hamburg']);

        // Assert
        self::assertSame(self::HAMBURG, $target->toPayload($draft)['city_id']);
        self::assertNull($target->validate($draft));
    }

    public function testAnOlderPayloadNamingAnUnknownCityWaitsForAChoice(): void
    {
        // Arrange
        $target = $this->makeTarget();
        $payload = ['name' => 'Cafe Nord', 'postcode' => '20095', 'city' => 'Atlantis'];

        // Act
        $error = $target->validate($target->fromPayload($payload));

        // Assert
        self::assertSame('location.validator_city_missing', $error);
        self::assertContains(['label' => 'admin_location.form_label_city', 'value' => 'Atlantis'], $target->summaryRows($payload));
    }

    public function testTheSummaryNamesTheCity(): void
    {
        // Act
        $rows = $this->makeTarget()->summaryRows(['name' => 'Cafe Nord', 'city_id' => self::HAMBURG]);

        // Assert
        self::assertContains(['label' => 'admin_location.form_label_city', 'value' => 'Hamburg'], $rows);
    }

    public function testAnEmptyCoordinateComesBackAsNullRatherThanAnEmptyString(): void
    {
        // Arrange
        $target = $this->makeTarget();

        // Act
        $draft = $target->fromPayload(['name' => 'Cafe', 'postcode' => '10115', 'longitude' => '', 'latitude' => '']);

        // Assert
        self::assertNull($target->toPayload($draft)['longitude']);
        self::assertNull($target->toPayload($draft)['latitude']);
    }

    public function testADraftMatchingAVisibleVenueByNameAndPostcodeIsRejected(): void
    {
        // Arrange
        $target = $this->makeTarget([$this->location(7, 'Cafe Central', '10115')]);

        // Act
        $error = $target->validate($this->draft('cafe central', '10115'));

        // Assert
        self::assertSame('location.validator_duplicate', $error);
    }

    public function testTheSameNameInAnotherPostcodeIsNotADuplicate(): void
    {
        // Arrange
        $target = $this->makeTarget([$this->location(7, 'Cafe Central', '10115')]);

        // Act
        $error = $target->validate($this->draft('Cafe Central', '20095'));

        // Assert
        self::assertNull($error);
    }

    public function testADraftWithoutANameIsRejected(): void
    {
        // Arrange
        $target = $this->makeTarget();

        // Act
        $error = $target->validate($this->draft('', '10115'));

        // Assert
        self::assertSame('location.validator_incomplete', $error);
    }

    public function testCreatePersistsTheVenueForTheProposerAndDispatchesTheCreateAction(): void
    {
        // Arrange
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('persist');
        $em->expects(self::once())->method('flush');
        $proposer = new User();
        $em->expects(self::once())->method('getReference')->with(User::class, 7)->willReturn($proposer);
        $dispatcher = $this->createMock(EntityActionDispatcher::class);
        $dispatcher->expects(self::once())->method('dispatch')->with(EntityAction::CreateLocation, 0);
        $target = $this->makeTarget(dispatcher: $dispatcher, em: $em);
        $draft = $this->draft('Cafe Central', '10115');

        // Act
        $target->create($draft, 7);

        // Assert
        self::assertSame($proposer, $draft->getUser());
        self::assertNotNull($draft->getCreatedAt());
    }

    public function testCanProposeFollowsTheScopeChainAndARole(): void
    {
        // Arrange
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('find')->willReturn(new User());

        // Act & Assert
        self::assertTrue($this->makeTarget(em: $em)->canPropose(5));
        self::assertFalse($this->makeTarget(em: $em, proposing: false)->canPropose(5));
        self::assertFalse($this->makeTarget(em: $em, granted: false)->canPropose(5));
    }

    /** @param list<Location> $visible */
    private function makeTarget(
        array $visible = [],
        ?EntityActionDispatcher $dispatcher = null,
        ?EntityManagerInterface $em = null,
        bool $proposing = true,
        bool $granted = true,
    ): SuggestionTarget {
        $repo = $this->createStub(LocationRepository::class);
        $repo->method('findAllForAdmin')->willReturn($visible);

        $filterService = $this->createStub(AdminLocationListFilterService::class);
        $filterService->method('getLocationIdFilter')->willReturn(LocationFilterResult::noFilter());

        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        $scope = $this->createStub(ScopeFilterService::class);
        $scope->method('allowsProposing')->willReturn($proposing);

        $security = $this->createStub(Security::class);
        $security->method('isGranted')->willReturn($granted);

        return new SuggestionTarget(
            $em ?? $this->createStub(EntityManagerInterface::class),
            $repo,
            $filterService,
            $dispatcher ?? $this->createStub(EntityActionDispatcher::class),
            $scope,
            $security,
            $translator,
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

    private function draft(string $name, string $postcode): Location
    {
        $draft = new Location();
        $draft->setName($name);
        $draft->setDescription('');
        $draft->setStreet('Hauptstrasse 1');
        $draft->setCityId(self::HAMBURG);
        $draft->setPostcode($postcode);

        return $draft;
    }

    private function location(int $id, string $name, string $postcode): Location
    {
        $location = $this->draft($name, $postcode);
        new ReflectionProperty(Location::class, 'id')->setValue($location, $id);

        return $location;
    }
}
