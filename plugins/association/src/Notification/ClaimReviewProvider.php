<?php declare(strict_types=1);

namespace Plugin\Association\Notification;

use App\Entity\User;
use App\Publisher\PluginSettings\Resolver;
use App\Service\Config\PluginService;
use App\Service\Notification\User\ReviewNotificationItem;
use App\Service\Notification\User\ReviewNotificationProviderInterface;
use InvalidArgumentException;
use Override;
use Plugin\Association\Entity\Claim;
use Plugin\Association\Kernel;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Service\ClaimService;
use Plugin\Association\Service\OrganizationService;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class ClaimReviewProvider implements ReviewNotificationProviderInterface
{
    public function __construct(
        private ClaimService $claims,
        private OrganizationService $organizations,
        private Resolver $resolver,
        private PluginService $plugins,
        private Security $security,
        private UrlGeneratorInterface $urlGenerator,
        private TranslatorInterface $translator,
    ) {}

    #[Override]
    public function getIdentifier(): string
    {
        return 'association_claims';
    }

    #[Override]
    public function getReviewItems(User $user): array
    {
        if (!in_array(Kernel::KEY, $this->plugins->getActiveList(), true)) {
            return [];
        }

        $claims = $this->claims->openInScope($this->resolver->resolveScopeId());
        if ($claims === [] || !$this->security->isGranted(RegisterChecker::ATTRIBUTE)) {
            return [];
        }

        $items = [];
        foreach ($claims as $claim) {
            $items[] = new ReviewNotificationItem(
                id: (string) $claim->getId(),
                description: $this->translator->trans('association_review.claim_description', [
                    '%account%' => (string) $claim->getUser()->getName(),
                    '%name%' => $claim->getDisplayName(),
                ]),
                icon: 'id-card',
                longDescription: $this->details($claim),
                detailUrl: $this->urlGenerator->generate('app_admin_association_claim', ['id' => $claim->getId()]),
                canApprove: false,
            );
        }

        return $items;
    }

    #[Override]
    public function approveItem(User $user, string $itemId): void
    {
        throw new InvalidArgumentException('A claim is approved on its review page, where the register entry is chosen.');
    }

    #[Override]
    public function denyItem(User $user, string $itemId): void
    {
        if (!$this->security->isGranted(RegisterChecker::ATTRIBUTE)) {
            throw new AccessDeniedException('Only the board can decline a claim.');
        }

        $organization = $this->organizations->current();
        $claim = $organization === null ? null : $this->claims->find($organization, (int) $itemId);
        if ($claim === null || !$claim->isOpen()) {
            throw new InvalidArgumentException('Claim not found.');
        }

        $this->claims->decline($claim);
    }

    private function details(Claim $claim): ?string
    {
        $lines = [];
        if ($claim->getMemberNumber() !== null) {
            $lines[] = $this->translator->trans('association_review.claim_number', ['%number%' => $claim->getMemberNumber()]);
        }
        if ($claim->getNote() !== null) {
            $lines[] = $claim->getNote();
        }

        return $lines === [] ? null : implode("\n", $lines);
    }
}
