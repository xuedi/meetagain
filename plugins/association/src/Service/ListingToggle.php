<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Entity\User;
use App\Service\Profile\ConfigPrivacyToggle;
use App\Service\Profile\ConfigPrivacyToggleProviderInterface;
use Override;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class ListingToggle implements ConfigPrivacyToggleProviderInterface
{
    public const string CSRF_TOKEN_ID = 'association_listing';

    public function __construct(
        private OrganizationService $organizations,
        private RegisterService $register,
        private UrlGeneratorInterface $urlGenerator,
    ) {}

    #[Override]
    public function getToggle(User $user): ?ConfigPrivacyToggle
    {
        $organization = $this->organizations->currentWhereActive();
        $member = $organization === null ? null : $this->register->linkedMember($organization, $user);
        if ($organization === null || $member === null || $member->isFormer($this->register->today())) {
            return null;
        }

        return new ConfigPrivacyToggle(
            labelKey: 'association_membership.toggle_listing',
            currentState: $member->isListed(),
            toggleUrl: $this->urlGenerator->generate('app_association_listing'),
            csrfTokenId: self::CSRF_TOKEN_ID,
            helpKey: 'association_membership.toggle_listing_help',
            helpParameters: ['%association%' => $organization->getName()],
        );
    }
}
