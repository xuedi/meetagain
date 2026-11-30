<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Entity\User;
use App\Service\Profile\ConfigPrivacyToggle;
use App\Service\Profile\ConfigPrivacyToggleProviderInterface;
use Override;
use Plugin\Association\Privacy\Consent;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class ConsentToggle implements ConfigPrivacyToggleProviderInterface
{
    public function __construct(
        private Consent $consent,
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
            labelKey: $this->consent->toggleLabel(),
            currentState: $this->register->consentOn($member, $this->consent) !== null,
            toggleUrl: $this->urlGenerator->generate('app_association_consent', ['kind' => $this->consent->value]),
            csrfTokenId: $this->consent->csrfTokenId(),
            helpKey: $this->consent->toggleHelp(),
            helpParameters: ['%association%' => $organization->getName()],
        );
    }
}
