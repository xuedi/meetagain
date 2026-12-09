<?php declare(strict_types=1);

namespace Plugin\Association\Privacy\Activity;

use Override;
use Plugin\Association\Privacy\Activity;
use Plugin\Association\Privacy\ActivityInterface;
use Plugin\Association\Privacy\LegalBasis;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: 14)]
final readonly class DonationActivity implements ActivityInterface
{
    #[Override]
    public function activity(): Activity
    {
        return new Activity(
            nameKey: 'association_privacy.activity_donation_name',
            purposeKey: 'association_privacy.activity_donation_purpose',
            subjectsKey: 'association_privacy.activity_donation_subjects',
            categoriesKey: 'association_privacy.activity_donation_categories',
            basis: LegalBasis::LegalObligation,
            retentionKey: 'association_privacy.activity_donation_retention',
        );
    }
}
