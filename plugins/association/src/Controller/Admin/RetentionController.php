<?php declare(strict_types=1);

namespace Plugin\Association\Controller\Admin;

use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\AdminTop;
use Plugin\Association\Entity\HoldReason;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Service\OrganizationService;
use Plugin\Association\Service\RetentionService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/association/books/retention')]
#[IsGranted(RegisterChecker::FINANCE_READ_ATTRIBUTE)]
final class RetentionController extends AbstractFinanceController implements AdminNavigationInterface, AdminTabsInterface
{
    public function __construct(
        TranslatorInterface $translator,
        OrganizationService $organizations,
        private readonly RetentionService $retention,
    ) {
        parent::__construct($translator, 'retention', $organizations);
    }

    #[Route('', name: 'app_admin_association_retention', methods: ['GET'])]
    public function list(): Response
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return $this->redirectToRoute('app_admin_association_organization');
        }

        return $this->render('@Association/admin/retention/list.html.twig', [
            'active' => $this->active(),
            'preview' => $this->retention->preview($organization),
            'holds' => $this->retention->holds($organization),
            'reasons' => HoldReason::cases(),
            'currentYear' => (int) $this->retention->today()->format('Y'),
            'adminTabs' => $this->getTabs(),
            'adminTop' => new AdminTop(info: [$this->heading($this->translator->trans('association_admin_retention.title'))]),
        ]);
    }

    #[Route('/holds', name: 'app_admin_association_retention_hold', methods: ['POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function hold(Request $request): Response
    {
        $organization = $this->organization();
        $this->requireToken($request, 'association_retention_hold');
        $reason = HoldReason::tryFrom($request->request->getString('reason')) ?? HoldReason::Other;
        $year = $request->request->getInt('year');
        if ($year > 1900) {
            $this->retention->addHold($organization, $year, $reason, $request->request->getString('note') ?: null, $this->actor());
        }

        return $this->redirectToRoute('app_admin_association_retention');
    }

    #[Route('/holds/{id}/lift', name: 'app_admin_association_retention_lift', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function lift(Request $request, int $id): Response
    {
        $hold = $this->retention->findHold($this->organization(), $id);
        if ($hold === null) {
            throw $this->createNotFoundException('Hold not found in the current association.');
        }
        $this->requireToken($request, 'association_retention_lift' . $id);
        $this->retention->liftHold($hold, $this->actor());

        return $this->redirectToRoute('app_admin_association_retention');
    }
}
