<?php declare(strict_types=1);

namespace Plugin\Association\Import;

enum Field: string
{
    case MemberNumber = 'member_number';
    case FirstName = 'first_name';
    case LastName = 'last_name';
    case FullName = 'full_name';
    case Email = 'email';
    case Phone = 'phone';
    case Mobile = 'mobile';
    case Street = 'street';
    case HouseNumber = 'house_number';
    case PostalCode = 'postal_code';
    case City = 'city';
    case MembershipType = 'membership_type';
    case JoinedOn = 'joined_on';
    case NoticeReceivedOn = 'notice_received_on';
    case ExitOn = 'exit_on';
    case ExitReason = 'exit_reason';
    case PayerNumber = 'payer_number';
    case ListingConsent = 'listing_consent';
    case PhotoConsent = 'photo_consent';
    case PublicationConsent = 'publication_consent';
    case PrivacyNoticeGivenOn = 'privacy_notice_given_on';
    case BirthDate = 'birth_date';
    case Iban = 'iban';
    case Bic = 'bic';
    case AccountHolder = 'account_holder';
    case MandateReference = 'mandate_reference';
    case MandateSignedOn = 'mandate_signed_on';
    case Ignore = 'ignore';

    public function isFinance(): bool
    {
        return in_array($this, [self::BirthDate, self::Iban, self::Bic, self::AccountHolder, self::MandateReference, self::MandateSignedOn], true);
    }

    public function label(): string
    {
        return 'association_admin_import.field_' . $this->value;
    }
}
