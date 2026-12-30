<?php declare(strict_types=1);

namespace App\Item\Location;

use App\Contribution\LocationSection;
use App\Contribution\Registry;
use App\Entity\Location;
use App\Entity\User;
use App\EntityActionDispatcher;
use App\Enum\EntityAction;
use App\Filter\Admin\Location\AdminLocationListFilterService;
use App\Repository\LocationRepository;
use App\Security\Permission\Attribute\PermissionAttribute;
use Doctrine\ORM\EntityManagerInterface;
use Module\Geo\Contract\DirectoryInterface;
use Module\Proposal\Contract\Change\TargetProviderInterface;
use Override;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class ChangeTarget implements TargetProviderInterface
{
    public const string TARGET_TYPE = 'location';
    public const string FIELD_CITY = 'cityId';

    private const string LEGACY_CITY_FIELD = 'city';
    private const array FIELDS = ['name', 'description', 'street', self::FIELD_CITY, self::LEGACY_CITY_FIELD, 'postcode', 'longitude', 'latitude'];
    private const array REQUIRED_FIELDS = ['name', 'description', 'street', self::FIELD_CITY, self::LEGACY_CITY_FIELD, 'postcode'];

    public function __construct(
        private EntityManagerInterface $em,
        private LocationRepository $repo,
        private AdminLocationListFilterService $filterService,
        private Registry $contributions,
        private EntityActionDispatcher $entityActionDispatcher,
        private Security $security,
        private RouterInterface $router,
        private TranslatorInterface $translator,
        private ValueKeeper $valueKeeper,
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
    public function getTargetLabel(int $targetId): ?string
    {
        return $this->visibleLocation($targetId)?->getName();
    }

    #[Override]
    public function getTargetUrl(int $targetId): ?string
    {
        if ($this->visibleLocation($targetId) === null) {
            return null;
        }

        return $this->router->generate('app_admin_location_edit', ['id' => $targetId]);
    }

    #[Override]
    public function getFieldLabel(string $field): string
    {
        return match (true) {
            $field === self::FIELD_CITY => $this->translator->trans('admin_location.form_label_city'),
            in_array($field, self::FIELDS, true) => $this->translator->trans('admin_location.form_label_' . $field),
            default => $field,
        };
    }

    #[Override]
    public function formatValue(string $field, ?string $value): string
    {
        if ($field !== self::FIELD_CITY || $value === null || $value === '') {
            return $value ?? '';
        }

        return $this->directory->findCity((int) $value, $this->translator->getLocale())?->label() ?? $value;
    }

    #[Override]
    public function isVisible(int $targetId): bool
    {
        return $this->visibleLocation($targetId) !== null;
    }

    #[Override]
    public function canPropose(int $userId, int $targetId): bool
    {
        $user = $this->em->find(User::class, $userId);

        return $user instanceof User && $this->security->isGranted('ROLE_USER') && $this->contributions->mayTouch(LocationSection::TYPE, $user, $targetId);
    }

    #[Override]
    public function canReview(int $userId, int $targetId): bool
    {
        return $this->security->isGranted(PermissionAttribute::LOCATION_CREATE) && $this->visibleLocation($targetId) !== null;
    }

    #[Override]
    public function validate(int $targetId, string $field, ?string $value): ?string
    {
        $location = $this->visibleLocation($targetId);
        if ($location === null) {
            return $this->translator->trans('location.validator_gone');
        }

        if (!in_array($field, self::FIELDS, true)) {
            return $this->translator->trans('location.validator_unknown_field');
        }

        $text = trim((string) $value);
        if ($text === '') {
            return in_array($field, self::REQUIRED_FIELDS, true) ? $this->translator->trans('location.validator_blank') : null;
        }

        $isCity = in_array($field, [self::FIELD_CITY, self::LEGACY_CITY_FIELD], true);

        return $isCity && $this->cityId($location, $field, $text) === null ? $this->translator->trans('location.validator_city_unknown') : null;
    }

    #[Override]
    public function apply(int $targetId, string $field, ?string $value): void
    {
        $location = $this->visibleLocation($targetId);
        if ($location === null) {
            return;
        }

        match ($field) {
            'name' => $location->setName((string) $value),
            'description' => $location->setDescription((string) $value),
            'street' => $location->setStreet((string) $value),
            self::FIELD_CITY, self::LEGACY_CITY_FIELD => $location->setCityId($this->cityId($location, $field, (string) $value)),
            'postcode' => $location->setPostcode((string) $value),
            'longitude' => $location->setLongitude($value === '' ? null : $value),
            'latitude' => $location->setLatitude($value === '' ? null : $value),
            default => null,
        };

        $this->em->flush();
        $this->entityActionDispatcher->dispatch(EntityAction::UpdateLocation, $targetId);
    }

    private function cityId(Location $location, string $field, string $value): ?int
    {
        $locale = $this->translator->getLocale();
        if ($field === self::FIELD_CITY) {
            return $this->directory->findCity((int) $value, $locale)?->id;
        }

        $latitude = $location->getLatitude();
        $longitude = $location->getLongitude();

        return $this->directory->findCityNamed(
            $value,
            $latitude === null ? null : (float) $latitude,
            $longitude === null ? null : (float) $longitude,
            $locale,
        )?->id;
    }

    private function visibleLocation(int $targetId): ?Location
    {
        if (!$this->filterService->isLocationAccessible($targetId) || $this->valueKeeper->find($targetId) !== null) {
            return null;
        }

        return $this->repo->find($targetId);
    }
}
