<?php declare(strict_types=1);

namespace Plugin\Association\Controller\Admin;

use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\Actions\AdminTopActionButton;
use App\Admin\Top\Actions\AdminTopActionForm;
use App\Admin\Top\AdminTop;
use App\Admin\Top\Infos\AdminTopInfoHtml;
use App\Entity\User;
use Plugin\Association\Entity\Claim;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Service\ClaimService;
use Plugin\Association\Service\OrganizationService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/association/register/claims')]
#[IsGranted(RegisterChecker::READ_ATTRIBUTE)]
final class ClaimController extends AbstractTabController implements AdminNavigationInterface, AdminTabsInterface
{
    public function __construct(
        TranslatorInterface $translator,
        private readonly OrganizationService $organizations,
        private readonly ClaimService $claims,
    ) {
        parent::__construct($translator, 'register');
    }

    #[Route('', name: 'app_admin_association_claims', methods: ['GET'])]
    public function list(): Response
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return $this->redirectToRoute('app_admin_association_organization');
        }

        $claims = $this->claims->pending($organization);
        $openCount = $this->claims->countOpen($organization);
        $summary = htmlspecialchars($this->translator->trans('association_admin_claims.summary_open'));
        $info = [new AdminTopInfoHtml(sprintf('<strong>%d</strong>&nbsp;%s', $openCount, $summary))];

        return $this->render('@Association/admin/claims/list.html.twig', [
            'active' => $this->active(),
            'claims' => $claims,
            'adminTabs' => $this->getTabs(),
            'adminTop' => new AdminTop(info: $info, actions: [$this->back('app_admin_association_register')]),
        ]);
    }

    #[Route('/{id}', name: 'app_admin_association_claim', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(Request $request, int $id): Response
    {
        $claim = $this->requireClaim($id);
        $search = trim((string) $request->query->get('q', ''));

        return $this->render('@Association/admin/claims/show.html.twig', [
            'active' => $this->active(),
            'claim' => $claim,
            'candidates' => $claim->isOpen() ? $this->claims->candidates($claim) : [],
            'search' => $search,
            'found' => $claim->isOpen() ? $this->claims->search($claim->getOrganization(), $search) : [],
            'adminTabs' => $this->getTabs(),
            'adminTop' => $this->top($claim),
        ]);
    }

    #[Route('/{id}/approve/{memberId}', name: 'app_admin_association_claim_approve', requirements: ['id' => '\d+', 'memberId' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function approve(Request $request, int $id, int $memberId): Response
    {
        $claim = $this->requireClaim($id);
        $this->requireToken($request, 'association_claim_approve' . $id . '_' . $memberId);
        if (!$this->claims->approve($claim, $memberId, $this->actor())) {
            throw $this->createNotFoundException('The claim cannot be approved for this member.');
        }

        return $this->redirectToRoute('app_admin_association_register_edit', ['id' => $memberId]);
    }

    #[Route('/{id}/decline', name: 'app_admin_association_claim_decline', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function decline(Request $request, int $id): Response
    {
        $claim = $this->requireClaim($id);
        $this->requireToken($request, 'association_claim_decline' . $id);
        $this->claims->decline($claim);

        return $this->redirectToRoute('app_admin_association_claims');
    }

    private function top(Claim $claim): AdminTop
    {
        $name = htmlspecialchars((string) $claim->getUser()->getName());
        $state = $claim->getState();
        $stateLabel = htmlspecialchars($this->translator->trans($state->label()));
        $info = [
            new AdminTopInfoHtml(sprintf('<strong>%s</strong>', $name)),
            new AdminTopInfoHtml(sprintf('<span class="tag %s is-medium">%s</span>', $state->tagVariant(), $stateLabel)),
        ];

        $actions = [];
        if ($claim->isOpen() && $this->isGranted(RegisterChecker::ATTRIBUTE)) {
            $actions[] = new AdminTopActionForm(
                label: $this->translator->trans('association_admin_claims.button_decline'),
                target: $this->generateUrl('app_admin_association_claim_decline', ['id' => $claim->getId()]),
                csrfTokenId: 'association_claim_decline' . $claim->getId(),
                icon: 'ban',
                variant: 'is-warning',
            );
        }
        $actions[] = $this->back('app_admin_association_claims');

        return new AdminTop(info: $info, actions: $actions);
    }

    private function back(string $route): AdminTopActionButton
    {
        return new AdminTopActionButton(label: $this->translator->trans('global.button_back'), target: $this->generateUrl($route), icon: 'arrow-left');
    }

    private function requireClaim(int $id): Claim
    {
        $organization = $this->organizations->current();
        $claim = $organization === null ? null : $this->claims->find($organization, $id);
        if ($claim === null) {
            throw $this->createNotFoundException('Claim not found in the current association.');
        }

        return $claim;
    }

    private function requireToken(Request $request, string $tokenId): void
    {
        if (!$this->isCsrfTokenValid($tokenId, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }

    private function actor(): ?User
    {
        $user = $this->getUser();

        return $user instanceof User ? $user : null;
    }
}
