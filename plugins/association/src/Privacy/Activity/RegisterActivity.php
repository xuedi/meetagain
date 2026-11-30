<?php declare(strict_types=1);

namespace Plugin\Association\Privacy\Activity;

use Override;
use Plugin\Association\Privacy\Activity;
use Plugin\Association\Privacy\ActivityInterface;
use Plugin\Association\Privacy\LegalBasis;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: 20)]
final readonly class RegisterActivity implements ActivityInterface
{
    #[Override]
    public function activity(): Activity
    {
        return new Activity(
            nameKey: 'association_privacy.activity_register_name',
            purposeKey: 'association_privacy.activity_register_purpose',
            subjectsKey: 'association_privacy.activity_register_subjects',
            categoriesKey: 'association_privacy.activity_register_categories',
            basis: LegalBasis::Contract,
            retentionKey: 'association_privacy.activity_register_retention',
        );
    }
}
