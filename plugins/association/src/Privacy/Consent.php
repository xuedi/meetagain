<?php declare(strict_types=1);

namespace Plugin\Association\Privacy;

use Plugin\Association\Activity\Messages\RegisterChanged;

enum Consent: string
{
    case Listing = 'listing';
    case Photos = 'photos';
    case Publication = 'publication';

    public function label(): string
    {
        return 'association_admin_register.consent_' . $this->value;
    }

    public function field(): string
    {
        return match ($this) {
            self::Listing => 'listingConsentOn',
            self::Photos => 'photoConsentOn',
            self::Publication => 'publicationConsentOn',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Listing => 'address-card',
            self::Photos => 'camera',
            self::Publication => 'newspaper',
        };
    }

    public function toggleLabel(): string
    {
        return 'association_membership.toggle_' . $this->value;
    }

    public function toggleHelp(): string
    {
        return 'association_membership.toggle_' . $this->value . '_help';
    }

    public function csrfTokenId(): string
    {
        return 'association_consent_' . $this->value;
    }

    public function change(bool $given): string
    {
        return match ($this) {
            self::Listing => $given ? RegisterChanged::LISTING_CONSENT_GIVEN : RegisterChanged::LISTING_CONSENT_WITHDRAWN,
            self::Photos => $given ? RegisterChanged::PHOTO_CONSENT_GIVEN : RegisterChanged::PHOTO_CONSENT_WITHDRAWN,
            self::Publication => $given ? RegisterChanged::PUBLICATION_CONSENT_GIVEN : RegisterChanged::PUBLICATION_CONSENT_WITHDRAWN,
        };
    }
}
