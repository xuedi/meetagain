<?php declare(strict_types=1);

namespace App\Service\Support;

use App\Entity\SupportRequest;
use App\Entity\User;
use App\Enum\SupportAudience;
use App\Service\Member\Restrictions;
use Override;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class RestrictionDetailProvider implements RequestDetailProviderInterface
{
    public function __construct(
        private Restrictions $restrictions,
        private Security $security,
        private TranslatorInterface $translator,
    ) {}

    #[Override]
    public function getDetails(SupportRequest $request): array
    {
        $requester = $request->getRequester();
        if (!$requester instanceof User) {
            return [];
        }

        $isAdmin = $this->security->isGranted('ROLE_ADMIN');
        $details = [];
        foreach ($this->restrictions->of($requester) as $restriction) {
            $concernsViewer = $restriction->isInForce && $restriction->audience === SupportAudience::Organizer;
            if (!$isAdmin && !$concernsViewer) {
                continue;
            }
            $label = $this->translator->trans($restriction->labelKey, $restriction->labelParams);
            $details[$label] = $restriction->reason ?? $this->translator->trans('restriction.no_reason');
        }

        return $details;
    }
}
