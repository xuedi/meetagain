<?php declare(strict_types=1);

namespace Plugin\Association\Privacy\Activity;

use Override;
use Plugin\Association\Privacy\Activity;
use Plugin\Association\Privacy\ActivityInterface;
use Plugin\Association\Privacy\LegalBasis;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: 16)]
final readonly class DuesActivity implements ActivityInterface
{
    #[Override]
    public function activity(): Activity
    {
        return new Activity(
            nameKey: 'association_privacy.activity_dues_name',
            purposeKey: 'association_privacy.activity_dues_purpose',
            subjectsKey: 'association_privacy.activity_dues_subjects',
            categoriesKey: 'association_privacy.activity_dues_categories',
            basis: LegalBasis::Contract,
            retentionKey: 'association_privacy.activity_dues_retention',
        );
    }
}
