<?php declare(strict_types=1);

namespace Plugin\Association\Notification;

use App\Entity\User;
use App\Service\Config\PluginService;
use App\Service\Notification\User\ReviewNotificationItem;
use App\Service\Notification\User\ReviewNotificationProviderInterface;
use InvalidArgumentException;
use Override;
use Plugin\Association\Entity\Body;
use Plugin\Association\Entity\SignatureRole;
use Plugin\Association\Kernel;
use Plugin\Association\Service\MinutesService;
use Plugin\Association\Service\OrganizationService;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class MinutesSignatureProvider implements ReviewNotificationProviderInterface
{
    public function __construct(
        private MinutesService $minutes,
        private OrganizationService $organizations,
        private PluginService $plugins,
        private UrlGeneratorInterface $urlGenerator,
        private TranslatorInterface $translator,
    ) {}

    #[Override]
    public function getIdentifier(): string
    {
        return 'association_minutes';
    }

    #[Override]
    public function getReviewItems(User $user): array
    {
        $organization = $this->organizations->currentWhereActive();
        if ($organization === null || !in_array(Kernel::KEY, $this->plugins->getActiveList(), true)) {
            return [];
        }

        $awaiting = [];
        foreach (Body::cases() as $body) {
            array_push($awaiting, ...$this->minutes->awaiting($organization, $user, $body));
        }
        $items = [];
        foreach ($awaiting as ['minutes' => $minutes, 'roles' => $roles]) {
            $items[] = new ReviewNotificationItem(
                id: (string) $minutes->getId(),
                description: $this->translator->trans('association_review.minutes_description', [
                    '%title%' => $minutes->getMeeting()->getAssembly()->getTitle(),
                ]),
                canDeny: false,
                icon: 'file-signature',
                longDescription: $this->translator->trans('association_review.minutes_details', [
                    '%roles%' => implode(', ', array_map(fn(SignatureRole $role): string => $this->translator->trans($role->label()), $roles)),
                ]),
                detailUrl: $this->urlGenerator->generate('app_association_minutes', ['minutes' => $minutes->getId()]),
                canApprove: false,
            );
        }

        return $items;
    }

    #[Override]
    public function approveItem(User $user, string $itemId): void
    {
        throw new InvalidArgumentException('Minutes are confirmed on their own page, after reading the text.');
    }

    #[Override]
    public function denyItem(User $user, string $itemId): void
    {
        throw new InvalidArgumentException('Minutes cannot be refused from the notification.');
    }
}
