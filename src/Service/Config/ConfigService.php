<?php declare(strict_types=1);

namespace App\Service\Config;

use App\Entity\Config;
use App\Enum\ConfigType;
use App\Repository\ConfigRepository;
use App\Service\AppStateService;
use Doctrine\ORM\EntityManagerInterface;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mime\Address;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

readonly class ConfigService
{
    private const string CACHE_KEY_PREFIX = 'config_';
    private const array SWITCHES = [
        'automatic_registration',
        'show_town_hall',
        'show_event_geo',
        'send_rsvp_notifications',
        'send_admin_notification',
        'email_delivery_sync_enabled',
        'send_event_reminders',
        'send_upcoming_digest',
        'tdm_reservation',
    ];
    public const array FOOTER_COLUMN_DEFAULTS = [
        'col1' => 'chrome.footer_col_help',
        'col2' => 'chrome.footer_col_platform',
        'col3' => 'chrome.footer_col_social',
        'col4' => 'chrome.footer_col_legal',
    ];

    private const string FOOTER_TITLE_KEY_PATTERN = '/^footer_col[1-4]_title_[a-z]{2,3}$/';

    public function __construct(
        private ConfigRepository $repo,
        private EntityManagerInterface $em,
        #[Autowire(service: 'cache.config')]
        private CacheInterface $cache,
        private AppStateService $appState,
    ) {}

    public function getHost(): string
    {
        return $this->getString('website_host', 'https://localhost');
    }

    public function getUrl(): string
    {
        return $this->getString('website_url', 'localhost');
    }

    public function getSeoDescription(string $context): string
    {
        return match ($context) {
            'events' => $this->getString('seo_description_events', ''),
            'members' => $this->getString('seo_description_members', ''),
            default => $this->getString('seo_description_default', ''),
        };
    }

    public function getEventCanonicalThreshold(): int
    {
        return $this->getInt('event_canonical_threshold', 20);
    }

    public function getSiteName(): string
    {
        return $this->getString('site_name', 'MeetAgain');
    }

    public function getSecurityContact(): string
    {
        return $this->getString('security_contact', '');
    }

    public function getSecurityEncryptionUrl(): string
    {
        return $this->getString('security_encryption_url', '');
    }

    public function getSecurityPreferredLanguages(): string
    {
        return $this->getString('security_preferred_languages', '');
    }

    public function getTdmPolicyUrl(): string
    {
        return $this->getString('tdm_policy_url', '');
    }

    public function isTdmReservationEnabled(): bool
    {
        return $this->getBoolean('tdm_reservation', true);
    }

    public function getSystemUserId(): int
    {
        return $this->getInt('system_user_id', 1);
    }

    public function getSiteLogoId(): ?int
    {
        $id = $this->getInt('site_logo_id', 0);

        return $id > 0 ? $id : null;
    }

    public function setSiteLogoId(?int $id): void
    {
        $this->setInt('site_logo_id', $id ?? 0);
    }

    public function getWebsiteImageId(): ?int
    {
        $id = $this->getInt('website_image_id', 0);

        return $id > 0 ? $id : null;
    }

    public function setWebsiteImageId(?int $id): void
    {
        $this->setInt('website_image_id', $id ?? 0);
    }

    public function getMailerAddress(): Address
    {
        return new Address($this->getString('email_sender_mail', 'sender@email.com'), $this->getString('email_sender_name', 'email sender'));
    }

    public function getReplyAddress(): ?Address
    {
        $address = $this->getString('email_reply_to', '');

        return $address === '' ? null : new Address($address);
    }

    public function isShowTownHall(): bool
    {
        return $this->getBoolean('show_town_hall', false);
    }

    public function isShowEventGeo(): bool
    {
        return $this->getBoolean('show_event_geo', false);
    }

    public function isAutomaticRegistration(): bool
    {
        return $this->getBoolean('automatic_registration', false);
    }

    public function isSendRsvpNotifications(): bool
    {
        return $this->getBoolean('send_rsvp_notifications', true);
    }

    public function isSendAdminNotification(): bool
    {
        return $this->getBoolean('send_admin_notification', true);
    }

    public function isEmailDeliverySyncEnabled(): bool
    {
        return $this->getBoolean('email_delivery_sync_enabled', false);
    }

    public function isEventRemindersEnabled(): bool
    {
        return $this->getBoolean('send_event_reminders', true);
    }

    public function isUpcomingDigestEnabled(): bool
    {
        return $this->getBoolean('send_upcoming_digest', true);
    }

    public function getBooleanConfigs(): array
    {
        return $this->repo->findBy(['type' => ConfigType::Boolean, 'name' => self::SWITCHES]);
    }

    public function toggleBoolean(string $name): bool
    {
        $setting = $this->repo->findOneBy(['name' => $name]);
        if ($setting === null) {
            throw new RuntimeException(sprintf("Config '%s' not found", $name));
        }

        $value = $setting->getValue() !== 'true';
        $setting->setValue($value ? 'true' : 'false');

        $this->em->persist($setting);
        $this->em->flush();
        $this->cache->delete(self::CACHE_KEY_PREFIX . $name);

        return $value;
    }

    public function footerTitleKey(string $column, string $locale): string
    {
        return sprintf('footer_%s_title_%s', $column, $locale);
    }

    public function getFooterColumnTitle(string $column, string $locale): string
    {
        $columns = array_keys(self::FOOTER_COLUMN_DEFAULTS);
        $keys = array_map(fn(string $each): string => $this->footerTitleKey($each, $locale), $columns);

        return $this->appState->getMany($keys)[$this->footerTitleKey($column, $locale)] ?? '';
    }

    public function saveForm(array $formData): void
    {
        $this->setString('website_url', $formData['url']);
        $this->setString('website_host', $formData['host']);
        $this->setString('email_sender_name', $formData['senderName']);
        $this->setString('email_sender_mail', $formData['senderEmail']);
        $this->setString('email_reply_to', trim((string) ($formData['replyEmail'] ?? '')));
        $this->setInt('system_user_id', $formData['systemUser']);
        foreach ($formData as $field => $value) {
            if (preg_match(self::FOOTER_TITLE_KEY_PATTERN, (string) $field) === 1) {
                $this->appState->set((string) $field, trim((string) $value));
            }
        }
    }

    public function saveSeoForm(array $formData): void
    {
        $this->setString('seo_description_default', $formData['seoDescriptionDefault'] ?? '');
        $this->setString('seo_description_events', $formData['seoDescriptionEvents'] ?? '');
        $this->setString('seo_description_members', $formData['seoDescriptionMembers'] ?? '');
    }

    public function saveEventCanonicalForm(array $formData): void
    {
        $this->setInt('event_canonical_threshold', (int) ($formData['eventCanonicalThreshold'] ?? 20));
    }

    public function getBoolean(string $name, bool $default = false): bool
    {
        return ($this->getCachedValue($name) ?? ($default ? 'true' : 'false')) === 'true';
    }

    public function getString(string $name, string $default): string
    {
        return $this->getCachedValue($name) ?? $default;
    }

    public function setString(string $name, string $value): void
    {
        $setting = $this->repo->findOneBy(['name' => $name]);
        if ($setting === null) {
            $setting = new Config();
            $setting->setName($name);
            $setting->setType(ConfigType::String);
        }
        $setting->setValue($value);

        $this->em->persist($setting);
        $this->em->flush();
        $this->cache->delete(self::CACHE_KEY_PREFIX . $name);
    }

    public function setBoolean(string $name, bool $value): void
    {
        $setting = $this->repo->findOneBy(['name' => $name]);
        if ($setting === null) {
            $setting = new Config();
            $setting->setName($name);
            $setting->setType(ConfigType::Boolean);
        }
        $setting->setValue($value ? 'true' : 'false');

        $this->em->persist($setting);
        $this->em->flush();
        $this->cache->delete(self::CACHE_KEY_PREFIX . $name);
    }

    public function forget(string $name): void
    {
        $this->cache->delete(self::CACHE_KEY_PREFIX . $name);
    }

    public function getInt(string $name, int $default): int
    {
        $value = $this->getCachedValue($name);

        return $value === null ? $default : (int) $value;
    }

    public function setInt(string $name, int $value): void
    {
        $setting = $this->repo->findOneBy(['name' => $name]);
        if ($setting === null) {
            $setting = new Config();
            $setting->setName($name);
            $setting->setType(ConfigType::Integer);
        }
        $setting->setValue((string) $value);

        $this->em->persist($setting);
        $this->em->flush();
        $this->cache->delete(self::CACHE_KEY_PREFIX . $name);
    }

    private function getCachedValue(string $name): ?string
    {
        return $this->cache->get(self::CACHE_KEY_PREFIX . $name, function (ItemInterface $item) use ($name): ?string {
            $item->expiresAfter(null);

            return $this->repo->findOneBy(['name' => $name])?->getValue();
        });
    }
}
