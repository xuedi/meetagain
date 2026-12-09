<?php declare(strict_types=1);

namespace Plugin\Association\Notification;

use App\Entity\User;
use App\Service\Config\PluginService;
use App\Service\Notification\User\ReviewNotificationItem;
use App\Service\Notification\User\ReviewNotificationProviderInterface;
use InvalidArgumentException;
use Override;
use Plugin\Association\Entity\Body;
use Plugin\Association\Kernel;
use Plugin\Association\Service\AssemblyService;
use Plugin\Association\Service\CircularService;
use Plugin\Association\Service\MeetingService;
use Plugin\Association\Service\OrganizationService;
use Plugin\Association\Service\RegisterService;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class CircularReplyProvider implements ReviewNotificationProviderInterface
{
    public function __construct(
        private OrganizationService $organizations,
        private AssemblyService $assemblies,
        private MeetingService $meetings,
        private CircularService $circulars,
        private RegisterService $register,
        private PluginService $plugins,
        private UrlGeneratorInterface $urlGenerator,
        private TranslatorInterface $translator,
    ) {}

    #[Override]
    public function getIdentifier(): string
    {
        return 'association_circulars';
    }

    #[Override]
    public function getReviewItems(User $user): array
    {
        $organization = $this->organizations->currentWhereActive();
        $member = $organization === null ? null : $this->register->linkedMember($organization, $user);
        if ($organization === null || $member === null || !in_array(Kernel::KEY, $this->plugins->getActiveList(), true)) {
            return [];
        }

        $circulars = [];
        foreach (Body::cases() as $body) {
            array_push($circulars, ...$this->assemblies->openCirculars($organization, $body));
        }
        $items = [];
        foreach ($circulars as $assembly) {
            $meeting = $assembly->getMeeting();
            $resolution = $meeting?->getResolutions()[0] ?? null;
            $voter = $meeting === null ? null : $this->meetings->voterFor($meeting, $member);
            if ($resolution === null || $voter === null || !$this->circulars->mayReply($resolution, $voter)) {
                continue;
            }
            $items[] = new ReviewNotificationItem(
                id: (string) $resolution->getId(),
                description: $this->translator->trans('association_review.circular_description', ['%title%' => $assembly->getTitle()]),
                canDeny: false,
                icon: 'envelope-open-text',
                longDescription: $this->translator->trans('association_review.circular_details', [
                    '%date%' => $this->circulars->respondBy($resolution)?->format('Y-m-d') ?? '',
                ]),
                detailUrl: $this->urlGenerator->generate($assembly->isBoard() ? 'app_association_board' : 'app_association_assembly'),
                canApprove: false,
            );
        }

        return $items;
    }

    #[Override]
    public function approveItem(User $user, string $itemId): void
    {
        throw new InvalidArgumentException('A circular is answered on its own page, after reading the text.');
    }

    #[Override]
    public function denyItem(User $user, string $itemId): void
    {
        throw new InvalidArgumentException('A circular is answered on its own page, after reading the text.');
    }
}
