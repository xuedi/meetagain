<?php declare(strict_types=1);

namespace Plugin\Association\Notification;

use App\Entity\User;
use App\Service\Config\PluginService;
use App\Service\Notification\User\ReviewNotificationItem;
use App\Service\Notification\User\ReviewNotificationProviderInterface;
use InvalidArgumentException;
use Override;
use Plugin\Association\Kernel;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Service\BankService;
use Plugin\Association\Service\CollectionService;
use Plugin\Association\Service\OrganizationService;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class FinanceReviewProvider implements ReviewNotificationProviderInterface
{
    private const int COLLECTION_DAYS = 7;

    public function __construct(
        private BankService $bank,
        private CollectionService $collections,
        private OrganizationService $organizations,
        private PluginService $plugins,
        private Security $security,
        private UrlGeneratorInterface $urlGenerator,
        private TranslatorInterface $translator,
    ) {}

    #[Override]
    public function getIdentifier(): string
    {
        return 'association_finance';
    }

    #[Override]
    public function getReviewItems(User $user): array
    {
        if (!in_array(Kernel::KEY, $this->plugins->getActiveList(), true)) {
            return [];
        }
        $organization = $this->organizations->current();
        if ($organization === null || !$this->security->isGranted(RegisterChecker::FINANCE_ATTRIBUTE)) {
            return [];
        }

        $items = [];
        $unassigned = $this->bank->countUnassigned($organization);
        if ($unassigned > 0) {
            $items[] = new ReviewNotificationItem(
                id: 'bank',
                description: $this->translator->trans('association_review.finance_unassigned', ['%count%' => $unassigned]),
                icon: 'building-columns',
                detailUrl: $this->urlGenerator->generate('app_admin_association_bank'),
                canApprove: false,
                canDeny: false,
            );
        }
        foreach ($this->collections->dueSoon($organization, self::COLLECTION_DAYS) as $collection) {
            if ($collection->isExported() && $collection->getBookedOn() !== null) {
                continue;
            }
            $items[] = new ReviewNotificationItem(
                id: 'collection-' . $collection->getId(),
                description: $this->translator->trans('association_review.finance_collection', [
                    '%date%' => $collection->getDueOn()->format('Y-m-d'),
                    '%state%' => $this->translator->trans($this->collections->stateOf($collection)->label()),
                ]),
                icon: 'money-bill-transfer',
                detailUrl: $this->urlGenerator->generate('app_admin_association_collections_show', ['id' => $collection->getId()]),
                canApprove: false,
                canDeny: false,
            );
        }

        return $items;
    }

    #[Override]
    public function approveItem(User $user, string $itemId): void
    {
        throw new InvalidArgumentException('Finance items are handled on their own pages.');
    }

    #[Override]
    public function denyItem(User $user, string $itemId): void
    {
        throw new InvalidArgumentException('Finance items are handled on their own pages.');
    }
}
