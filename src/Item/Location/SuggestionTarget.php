<?php declare(strict_types=1);

namespace App\Item\Location;

use App\Contribution\LocationSection;
use App\Contribution\ScopeFilterService;
use App\Entity\Location;
use App\Entity\User;
use App\EntityActionDispatcher;
use App\Enum\EntityAction;
use App\Filter\Admin\Location\AdminLocationListFilterService;
use App\Form\LocationType;
use App\Repository\LocationRepository;
use App\Security\Permission\Attribute\PermissionAttribute;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use Module\Geo\Contract\DirectoryInterface;
use Module\Proposal\Contract\Suggestion\TargetProviderInterface;
use Override;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class SuggestionTarget implements TargetProviderInterface
{
    public const string TARGET_TYPE = 'location';

    public function __construct(
        private EntityManagerInterface $em,
        private LocationRepository $repo,
        private AdminLocationListFilterService $filterService,
        private EntityActionDispatcher $entityActionDispatcher,
        private ScopeFilterService $scope,
        private Security $security,
        private TranslatorInterface $translator,
        private DirectoryInterface $directory,
    ) {}

    #[Override]
    public function getPluginKey(): string
    {
        return '';
    }

    #[Override]
    public function getTargetType(): string
    {
        return self::TARGET_TYPE;
    }

    #[Override]
    public function getLabelKey(): string
    {
        return 'location.type_label';
    }

    #[Override]
    public function getFormType(): string
    {
        return LocationType::class;
    }

    #[Override]
    public function newDraft(): object
    {
        return new Location();
    }

    #[Override]
    public function fromPayload(array $payload): object
    {
        $draft = new Location();
        $draft->setName($this->text($payload, 'name'));
        $draft->setDescription($this->text($payload, 'description'));
        $draft->setStreet($this->text($payload, 'street'));
        $draft->setPostcode($this->text($payload, 'postcode'));
        $draft->setLongitude($this->optionalText($payload, 'longitude'));
        $draft->setLatitude($this->optionalText($payload, 'latitude'));
        $draft->setCityId($this->cityId($payload));

        return $draft;
    }

    #[Override]
    public function toPayload(object $draft): array
    {
        $location = $this->location($draft);

        return [
            'name' => (string) $location->getName(),
            'description' => (string) $location->getDescription(),
            'street' => (string) $location->getStreet(),
            'postcode' => (string) $location->getPostcode(),
            'longitude' => $location->getLongitude(),
            'latitude' => $location->getLatitude(),
            'city_id' => $location->getCityId(),
        ];
    }

    #[Override]
    public function describe(array $payload): string
    {
        $name = $this->text($payload, 'name');
        $city = $this->cityName($payload);

        return $city === '' ? $name : $this->translator->trans('location.suggestion_description', ['%name%' => $name, '%city%' => $city]);
    }

    #[Override]
    public function summaryRows(array $payload): array
    {
        $rows = [];
        foreach (['name', 'description', 'street', 'postcode', 'city'] as $field) {
            $rows[] = [
                'label' => $this->translator->trans('admin_location.form_label_' . $field),
                'value' => $field === 'city' ? $this->cityName($payload) : $this->text($payload, $field),
            ];
        }

        return $rows;
    }

    #[Override]
    public function canPropose(int $userId): bool
    {
        $user = $this->em->find(User::class, $userId);

        return $user instanceof User && $this->security->isGranted('ROLE_USER') && $this->scope->allowsProposing(LocationSection::TYPE, $user);
    }

    #[Override]
    public function canReview(int $userId): bool
    {
        return $this->security->isGranted(PermissionAttribute::LOCATION_CREATE);
    }

    #[Override]
    public function validate(object $draft): ?string
    {
        $location = $this->location($draft);
        $name = trim((string) $location->getName());
        $postcode = trim((string) $location->getPostcode());
        if ($name === '' || $postcode === '') {
            return $this->translator->trans('location.validator_incomplete');
        }

        if ($location->getCityId() === null && $this->directory->hasCities()) {
            return $this->translator->trans('location.validator_city_missing');
        }

        return $this->isDuplicate($location, $name, $postcode) ? $this->translator->trans('location.validator_duplicate') : null;
    }

    #[Override]
    public function create(object $draft, int $proposerId): int
    {
        $location = $this->location($draft);
        $location->setUser($this->em->getReference(User::class, $proposerId));
        $location->setCreatedAt(new DateTimeImmutable());

        $this->em->persist($location);
        $this->em->flush();

        $createdId = (int) $location->getId();
        $this->entityActionDispatcher->dispatch(EntityAction::CreateLocation, $createdId);

        return $createdId;
    }

    private function location(object $draft): Location
    {
        if (!$draft instanceof Location) {
            throw new InvalidArgumentException(sprintf('Expected a Location draft, got %s', $draft::class));
        }

        return $draft;
    }

    private function isDuplicate(Location $draft, string $name, string $postcode): bool
    {
        $visible = $this->repo->findAllForAdmin($this->filterService->getLocationIdFilter()->getLocationIds());

        foreach ($visible as $existing) {
            if (
                $existing->getId() !== $draft->getId()
                && strcasecmp(trim((string) $existing->getName()), $name) === 0
                && strcasecmp(trim((string) $existing->getPostcode()), $postcode) === 0
            ) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, scalar|null> $payload */
    private function cityId(array $payload): ?int
    {
        if (is_int($payload['city_id'] ?? null)) {
            return $payload['city_id'];
        }

        $latitude = $this->optionalText($payload, 'latitude');
        $longitude = $this->optionalText($payload, 'longitude');

        return $this->directory->findCityNamed(
            $this->text($payload, 'city'),
            $latitude === null ? null : (float) $latitude,
            $longitude === null ? null : (float) $longitude,
            $this->translator->getLocale(),
        )?->id;
    }

    /** @param array<string, scalar|null> $payload */
    private function cityName(array $payload): string
    {
        $cityId = $this->cityId($payload);
        $city = $cityId === null ? null : $this->directory->findCity($cityId, $this->translator->getLocale());

        return $city->name ?? $this->text($payload, 'city');
    }

    /** @param array<string, scalar|null> $payload */
    private function text(array $payload, string $field): string
    {
        return (string) ($payload[$field] ?? '');
    }

    /** @param array<string, scalar|null> $payload */
    private function optionalText(array $payload, string $field): ?string
    {
        $value = (string) ($payload[$field] ?? '');

        return $value === '' ? null : $value;
    }
}
