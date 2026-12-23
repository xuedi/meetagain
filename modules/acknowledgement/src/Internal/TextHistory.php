<?php declare(strict_types=1);

namespace Module\Acknowledgement\Internal;

use Module\Acknowledgement\Contract\Outcome;
use Module\Acknowledgement\Internal\Entity\Version;

final readonly class TextHistory
{
    /**
     * @param list<Version> $versions every version of one page, newest first
     */
    public function __construct(
        private array $versions,
    ) {}

    public function isMandatory(Version $version, string $locale): bool
    {
        foreach ($this->sharingTheText($version, $locale) as $sharing) {
            if ($sharing->isMandatory()) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<array{userId: int, versionId: int, locale: string, localeChecksum: string, outcome: Outcome}> $answers one member's
     */
    public function standing(Version $version, string $locale, array $answers): Standing
    {
        if (!$this->isAskedOf($version, $locale)) {
            return Standing::Settled;
        }

        $isMandatory = $this->isMandatory($version, $locale);
        $standing = Standing::Open;
        foreach ($answers as $answer) {
            $isAboutThisText = $answer['versionId'] === $version->getId() || $answer['localeChecksum'] === $version->getLocaleChecksum($locale);
            if (!$isAboutThisText) {
                continue;
            }
            if ($answer['outcome'] === Outcome::Acknowledged || !$isMandatory) {
                return Standing::Settled;
            }
            if ($this->wasMandatory($answer['versionId'], $answer['locale'])) {
                $standing = Standing::Refused;
            }
        }

        return $standing;
    }

    public function introducedBy(Version $version, string $locale): Version
    {
        return array_last($this->sharingTheText($version, $locale)) ?? $version;
    }

    private function isAskedOf(Version $version, string $locale): bool
    {
        return $this->introducedBy($version, $locale)->isConsentRequired();
    }

    private function wasMandatory(int $versionId, string $locale): bool
    {
        foreach ($this->versions as $version) {
            if ($version->getId() === $versionId) {
                return $this->isMandatory($version, $locale);
            }
        }

        return false;
    }

    /**
     * @return list<Version> this version and the ones right before it that say the same in the locale, newest first
     */
    private function sharingTheText(Version $version, string $locale): array
    {
        $sharing = [];
        foreach ($this->versions as $candidate) {
            if ($candidate->getNumber() > $version->getNumber()) {
                continue;
            }
            if ($candidate->getLocaleChecksum($locale) !== $version->getLocaleChecksum($locale)) {
                break;
            }
            $sharing[] = $candidate;
        }

        return $sharing;
    }
}
