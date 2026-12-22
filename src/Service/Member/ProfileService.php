<?php declare(strict_types=1);

namespace App\Service\Member;

use App\Activity\ActivityService;
use App\Activity\Messages\ChangedUsername;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Module\Geo\Contract\DirectoryInterface;

final readonly class ProfileService
{
    public const int NAME_STORAGE_LIMIT = 64;
    public const string LOCATION_PROMPT = 'prompt.location';

    public function __construct(
        private EntityManagerInterface $em,
        private ActivityService $activityService,
        private DirectoryInterface $directory,
    ) {}

    public function update(User $user, string $name, ?string $bio, bool $public): void
    {
        $this->rename($user, $name);
        $user->setBio($bio);
        $user->setPublic($public);

        $this->em->persist($user);
        $this->em->flush();
    }

    /**
     * @param array<string, ?string> $flags country code or null for the language's own badge, keyed by language code
     */
    public function changeLanguages(User $user, string $locale, array $flags = []): void
    {
        $user->setLocale($locale);
        foreach ($flags as $code => $country) {
            $user->setLanguageFlag($code, $country);
        }

        $this->em->flush();
    }

    public function relocate(User $user, ?int $cityId): void
    {
        $user->setCityId($cityId);
        if ($cityId === null) {
            $user->setInfoPanelHidden(self::LOCATION_PROMPT, true);
        }
        $this->em->flush();
    }

    public function asksForLocation(User $user): bool
    {
        if ($user->getCityId() !== null || $user->isInfoPanelHidden(self::LOCATION_PROMPT)) {
            return false;
        }

        return $this->directory->hasCities();
    }

    public const string NAME_VIOLATION_MESSAGE = 'security.validator_username_max';

    public function nameLimitExceeded(?string $current, string $name): ?int
    {
        if (mb_strlen($name) > self::NAME_STORAGE_LIMIT) {
            return self::NAME_STORAGE_LIMIT;
        }

        if ($name !== $current && mb_strlen($name) > User::NAME_MAX_LENGTH) {
            return User::NAME_MAX_LENGTH;
        }

        return null;
    }

    private function rename(User $user, string $name): void
    {
        $previous = $user->getName();
        if ($previous === $name) {
            return;
        }

        $this->activityService->log(ChangedUsername::TYPE, $user, ['old' => $previous, 'new' => $name]);
        $user->setName($name);
    }
}
