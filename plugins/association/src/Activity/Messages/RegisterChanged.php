<?php declare(strict_types=1);

namespace Plugin\Association\Activity\Messages;

use App\Activity\MessageAbstract;
use InvalidArgumentException;

class RegisterChanged extends MessageAbstract
{
    public const string TYPE = 'association.register_changed';

    public const string RECORDED = 'recorded';
    public const string UPDATED = 'updated';
    public const string NOTICE_RECORDED = 'notice_recorded';
    public const string NOTICE_WITHDRAWN = 'notice_withdrawn';
    public const string EXIT_RECORDED = 'exit_recorded';
    public const string ACCOUNT_LINKED = 'account_linked';
    public const string ACCOUNT_UNLINKED = 'account_unlinked';
    public const string INVITATION_SENT = 'invitation_sent';
    public const string INVITATION_ACCEPTED = 'invitation_accepted';
    public const string LISTING_CONSENT_GIVEN = 'listing_consent_given';
    public const string LISTING_CONSENT_WITHDRAWN = 'listing_consent_withdrawn';
    public const string PHOTO_CONSENT_GIVEN = 'photo_consent_given';
    public const string PHOTO_CONSENT_WITHDRAWN = 'photo_consent_withdrawn';
    public const string PUBLICATION_CONSENT_GIVEN = 'publication_consent_given';
    public const string PUBLICATION_CONSENT_WITHDRAWN = 'publication_consent_withdrawn';
    public const string PSEUDONYMISED = 'pseudonymised';
    public const string IMPORTED = 'imported';
    public const string IMPORT_UNDONE = 'import_undone';

    private const array CHANGES = [
        self::RECORDED,
        self::UPDATED,
        self::NOTICE_RECORDED,
        self::NOTICE_WITHDRAWN,
        self::EXIT_RECORDED,
        self::ACCOUNT_LINKED,
        self::ACCOUNT_UNLINKED,
        self::INVITATION_SENT,
        self::INVITATION_ACCEPTED,
        self::LISTING_CONSENT_GIVEN,
        self::LISTING_CONSENT_WITHDRAWN,
        self::PHOTO_CONSENT_GIVEN,
        self::PHOTO_CONSENT_WITHDRAWN,
        self::PUBLICATION_CONSENT_GIVEN,
        self::PUBLICATION_CONSENT_WITHDRAWN,
        self::PSEUDONYMISED,
        self::IMPORTED,
        self::IMPORT_UNDONE,
    ];

    public function getType(): string
    {
        return self::TYPE;
    }

    public function validate(): MessageAbstract
    {
        $this->ensureHasKey('member_id');
        $this->ensureIsNumeric('member_id');
        $this->ensureHasKey('member_number');
        $this->ensureIsNumeric('member_number');
        $this->ensureHasKey('change');
        if (!in_array($this->meta['change'], self::CHANGES, true)) {
            throw new InvalidArgumentException(sprintf("Unknown change '%s' in %s", (string) $this->meta['change'], self::TYPE));
        }

        return $this;
    }

    protected function renderText(): string
    {
        return $this->translator->trans('association_activity.' . $this->meta['change'], ['%number%' => $this->meta['member_number']]);
    }
}
