<?php declare(strict_types=1);

namespace Plugin\Association\Notification;

use App\Entity\User;
use App\Publisher\PluginSettings\Resolver;
use App\Service\Config\PluginService;
use App\Service\Notification\User\ReviewNotificationItem;
use App\Service\Notification\User\ReviewNotificationProviderInterface;
use InvalidArgumentException;
use Override;
use Plugin\Association\Entity\Motion;
use Plugin\Association\Kernel;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Service\MotionService;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class MotionReviewProvider implements ReviewNotificationProviderInterface
{
    public function __construct(
        private MotionService $motions,
        private Resolver $resolver,
        private PluginService $plugins,
        private Security $security,
        private UrlGeneratorInterface $urlGenerator,
        private TranslatorInterface $translator,
    ) {}

    #[Override]
    public function getIdentifier(): string
    {
        return 'association_motions';
    }

    #[Override]
    public function getReviewItems(User $user): array
    {
        if (!in_array(Kernel::KEY, $this->plugins->getActiveList(), true) || !$this->security->isGranted(RegisterChecker::ATTRIBUTE)) {
            return [];
        }

        $items = [];
        foreach ($this->motions->receivedInScope($this->resolver->resolveScopeId()) as $motion) {
            $items[] = new ReviewNotificationItem(
                id: (string) $motion->getId(),
                description: $this->translator->trans('association_review.motion_description', [
                    '%number%' => $motion->getNumber(),
                    '%title%' => $motion->getTitle(),
                ]),
                canDeny: false,
                icon: 'file-signature',
                longDescription: $this->details($motion),
                detailUrl: $this->urlGenerator->generate('app_admin_association_motions_show', ['id' => $motion->getId()]),
                canApprove: false,
            );
        }

        return $items;
    }

    #[Override]
    public function approveItem(User $user, string $itemId): void
    {
        throw new InvalidArgumentException('A motion is admitted on its own page, where the assembly is chosen.');
    }

    #[Override]
    public function denyItem(User $user, string $itemId): void
    {
        throw new InvalidArgumentException('A motion is refused on its own page, with a reason.');
    }

    private function details(Motion $motion): string
    {
        $assembly = $motion->getAssembly();
        $target = $assembly === null ? $this->translator->trans('association_review.motion_inbox') : $assembly->getTitle();

        return $this->translator->trans('association_review.motion_details', [
            '%member%' => $motion->getMember()->getDisplayName(),
            '%assembly%' => $target,
        ]);
    }
}
