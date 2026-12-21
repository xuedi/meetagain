<?php declare(strict_types=1);

namespace App\Entity\Session;

use App\Enum\ConsentType;
use DateTimeImmutable;
use JsonSerializable;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Throwable;

class Consent implements JsonSerializable
{
    public const string SESSION_NAME = 'session_key_consent';
    public const string TYPE_COOKIES = 'consent_cookies';
    public const string TYPE_OSM = 'consent_cookies_osm';
    public const string TYPE_EXTERNAL_MEDIA = 'consent_cookies_external_media';

    public function __construct(
        private ?ConsentType $cookies = ConsentType::Unknown,
        private ?ConsentType $osm = ConsentType::Unknown,
        private ?ConsentType $externalMedia = ConsentType::Unknown,
    ) {}

    public function getCookies(): ConsentType
    {
        return $this->cookies;
    }

    public function setCookies(ConsentType $consentType): void
    {
        $this->cookies = $consentType;
    }

    public function getOsm(): ConsentType
    {
        return $this->osm;
    }

    public function setOsm(ConsentType $consentType): void
    {
        $this->osm = $consentType;
    }

    public function hasOsmConsent(): bool
    {
        return $this->osm === ConsentType::Granted;
    }

    public function getExternalMedia(): ConsentType
    {
        return $this->externalMedia;
    }

    public function setExternalMedia(ConsentType $consentType): void
    {
        $this->externalMedia = $consentType;
    }

    /** @return list<Cookie> */
    public function getHtmlCookies(): array
    {
        $cookieExpires = new DateTimeImmutable('+6 months');
        $choices = [
            self::TYPE_OSM => $this->getOsm(),
            self::TYPE_EXTERNAL_MEDIA => $this->getExternalMedia(),
            self::TYPE_COOKIES => $this->getCookies(),
        ];

        $cookies = [];
        foreach ($choices as $name => $choice) {
            if ($choice !== ConsentType::Unknown) {
                $cookies[] = new Cookie(name: $name, value: $choice->value, expire: $cookieExpires, httpOnly: false);
            }
        }

        return $cookies;
    }

    public function fillUnknownFrom(self $other): void
    {
        if ($this->cookies === ConsentType::Unknown) {
            $this->cookies = $other->getCookies();
        }
        if ($this->osm === ConsentType::Unknown) {
            $this->osm = $other->getOsm();
        }
        if ($this->externalMedia === ConsentType::Unknown) {
            $this->externalMedia = $other->getExternalMedia();
        }
    }

    public static function createByCookies(InputBag $cookies): self
    {
        $consent = new self();
        foreach ($cookies as $key => $value) {
            switch ($key) {
                case self::TYPE_OSM:
                    $consent->osm = ConsentType::tryFrom((string) $value) ?? ConsentType::Unknown;
                    break;
                case self::TYPE_EXTERNAL_MEDIA:
                    $consent->externalMedia = ConsentType::tryFrom((string) $value) ?? ConsentType::Unknown;
                    break;
                case self::TYPE_COOKIES:
                    $consent->cookies = ConsentType::tryFrom((string) $value) ?? ConsentType::Unknown;
                    break;
            }
        }

        return $consent;
    }

    public static function getBySession(SessionInterface $session): self
    {
        $consent = new self();
        try {
            $json = $session->get(self::SESSION_NAME);
            $data = json_decode((string) $json, true, 512, JSON_THROW_ON_ERROR);
            $consent->setCookies(ConsentType::from($data[self::TYPE_COOKIES] ?? 'unknown'));
            $consent->setOsm(ConsentType::from($data[self::TYPE_OSM] ?? 'unknown'));
            $consent->setExternalMedia(ConsentType::from($data[self::TYPE_EXTERNAL_MEDIA] ?? 'unknown'));
        } catch (Throwable $e) {
            unset($e); // Session data missing/invalid - return empty consent object with default values
        }

        return $consent;
    }

    public function save(SessionInterface $session): void
    {
        $session->set(self::SESSION_NAME, json_encode($this->jsonSerialize()));
    }

    public function jsonSerialize(): array
    {
        return [
            self::TYPE_COOKIES => $this->getCookies()->value,
            self::TYPE_OSM => $this->getOsm()->value,
            self::TYPE_EXTERNAL_MEDIA => $this->getExternalMedia()->value,
        ];
    }
}
