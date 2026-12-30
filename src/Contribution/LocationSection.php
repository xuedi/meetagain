<?php declare(strict_types=1);

namespace App\Contribution;

use App\Entity\Location;
use App\Entity\User;
use App\Filter\Event\EventFilterService;
use App\Form\LocationType;
use App\Item\Location\ChangeTarget;
use App\Item\Location\ValueKeeper;
use App\Repository\EventRepository;
use App\Repository\LocationRepository;
use Module\Proposal\Contract\Change\FieldChange;
use Override;
use Symfony\Component\Form\FormInterface;

readonly class LocationSection implements RowFormInterface
{
    public const string TYPE = 'location';

    private const array PROPOSABLE_FIELDS = ['name', 'description', 'street', ChangeTarget::FIELD_CITY, 'postcode', 'longitude', 'latitude'];

    public function __construct(
        private LocationRepository $locationRepo,
        private EventRepository $eventRepo,
        private EventFilterService $eventFilter,
        private ScopeFilterService $scope,
        private ValueKeeper $valueKeeper,
    ) {}

    #[Override]
    public function getType(): string
    {
        return self::TYPE;
    }

    #[Override]
    public function getPluginKey(): string
    {
        return '';
    }

    #[Override]
    public function mayTouch(User $user, int|string $id): bool
    {
        $id = (int) $id;
        if ($this->locationRepo->find($id) === null || $this->valueKeeper->find($id) !== null) {
            return false;
        }

        if ($this->eventFilter->getAccessibleEventIds($this->eventRepo->findIdsByLocation($id)) !== []) {
            return true;
        }

        return $this->scope->allows(self::TYPE, $id, $user);
    }

    #[Override]
    public function getTargetType(): string
    {
        return ChangeTarget::TARGET_TYPE;
    }

    #[Override]
    public function getFormType(): string
    {
        return LocationType::class;
    }

    #[Override]
    public function draftFor(int|string $id): ?Draft
    {
        $venue = $this->locationRepo->find((int) $id);

        return $venue === null ? null : new Draft($this->detachedCopy($venue), (string) $venue->getName(), 'contribution.correct_intro');
    }

    #[Override]
    public function changesFrom(int|string $id, FormInterface $form): array
    {
        $venue = $this->locationRepo->find((int) $id);
        $submitted = $form->getData();
        if ($venue === null || !$submitted instanceof Location) {
            return [];
        }

        $before = $this->fieldValues($venue);
        $after = $this->fieldValues($submitted);

        $changes = [];
        foreach (self::PROPOSABLE_FIELDS as $field) {
            $changes[] = new FieldChange($field, $before[$field] ?? null, $after[$field] ?? null);
        }

        return $changes;
    }

    private function detachedCopy(Location $venue): Location
    {
        $copy = new Location();
        $copy->setName((string) $venue->getName());
        $copy->setDescription((string) $venue->getDescription());
        $copy->setStreet((string) $venue->getStreet());
        $copy->setCityId($venue->getCityId());
        $copy->setPostcode((string) $venue->getPostcode());
        $copy->setLongitude($venue->getLongitude());
        $copy->setLatitude($venue->getLatitude());

        return $copy;
    }

    /**
     * @return array<string, ?string>
     */
    private function fieldValues(Location $venue): array
    {
        $cityId = $venue->getCityId();

        return [
            'name' => $venue->getName(),
            'description' => $venue->getDescription(),
            'street' => $venue->getStreet(),
            ChangeTarget::FIELD_CITY => $cityId === null ? null : (string) $cityId,
            'postcode' => $venue->getPostcode(),
            'longitude' => $venue->getLongitude(),
            'latitude' => $venue->getLatitude(),
        ];
    }
}
