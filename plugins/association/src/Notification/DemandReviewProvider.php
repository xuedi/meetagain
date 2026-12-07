<?php declare(strict_types=1);

namespace Plugin\Association\Notification;

use App\Entity\User;
use App\Publisher\PluginSettings\Resolver;
use App\Service\Config\PluginService;
use App\Service\Notification\User\ReviewNotificationItem;
use App\Service\Notification\User\ReviewNotificationProviderInterface;
use InvalidArgumentException;
use Override;
use Plugin\Association\Kernel;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Service\DemandService;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class DemandReviewProvider implements ReviewNotificationProviderInterface
{
    public function __construct(
        private DemandService $demands,
        private Resolver $resolver,
        private PluginService $plugins,
        private Security $security,
        private UrlGeneratorInterface $urlGenerator,
        private TranslatorInterface $translator,
    ) {}

    #[Override]
    public function getIdentifier(): string
    {
        return 'association_demands';
    }

    #[Override]
    public function getReviewItems(User $user): array
    {
        if (!in_array(Kernel::KEY, $this->plugins->getActiveList(), true) || !$this->security->isGranted(RegisterChecker::ATTRIBUTE)) {
            return [];
        }

        $items = [];
        $today = $this->demands->today();
        foreach ($this->demands->metInScope($this->resolver->resolveScopeId()) as $demand) {
            $counter = $this->demands->counter($demand, $today);
            $items[] = new ReviewNotificationItem(
                id: (string) $demand->getId(),
                description: $this->translator->trans('association_review.demand_description', ['%purpose%' => mb_substr($demand->getPurpose(), 0, 120)]),
                canDeny: false,
                icon: 'hand',
                longDescription: $this->translator->trans('association_review.demand_details', [
                    '%valid%' => $counter['valid'],
                    '%threshold%' => $counter['threshold'],
                    '%date%' => $counter['metOn']?->format('Y-m-d') ?? '',
                ]),
                detailUrl: $this->urlGenerator->generate('app_admin_association_demands_show', ['id' => $demand->getId()]),
                canApprove: false,
            );
        }

        return $items;
    }

    #[Override]
    public function approveItem(User $user, string $itemId): void
    {
        throw new InvalidArgumentException('A demand is answered on its own page, by convening or refusing.');
    }

    #[Override]
    public function denyItem(User $user, string $itemId): void
    {
        throw new InvalidArgumentException('A demand is refused on its own page, with a reason.');
    }
}
