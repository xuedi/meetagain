<?php declare(strict_types=1);

namespace Plugin\Association\Controller\Admin;

use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\AdminTop;
use App\Admin\Top\Infos\AdminTopInfoHtml;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Service\DunningService;
use Plugin\Association\Service\OrganizationService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/association/dunning')]
#[IsGranted(RegisterChecker::FINANCE_READ_ATTRIBUTE)]
final class DunningController extends AbstractFinanceController implements AdminNavigationInterface, AdminTabsInterface
{
    public function __construct(
        TranslatorInterface $translator,
        OrganizationService $organizations,
        private readonly DunningService $dunning,
    ) {
        parent::__construct($translator, 'dunning', $organizations);
    }

    #[Route('', name: 'app_admin_association_dunning', methods: ['GET'])]
    public function list(): Response
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return $this->redirectToRoute('app_admin_association_organization');
        }

        $groups = $this->dunning->overdue($organization);
        $due = 0;
        foreach ($groups as $group) {
            $due += $group['due'] ? 1 : 0;
        }
        $info = [new AdminTopInfoHtml($this->summary(count($groups), 'association_admin_dunning.summary_payers'))];
        if ($due > 0) {
            $info[] = $this->tagInfo('is-warning', 'association_admin_dunning.tag_due', ['%count%' => $due]);
        }

        return $this->render('@Association/admin/dunning/list.html.twig', [
            'active' => $this->active(),
            'groups' => $groups,
            'levels' => $organization->getDunningLevels(),
            'currency' => $organization->getCurrency(),
            'adminTabs' => $this->getTabs(),
            'adminTop' => new AdminTop(info: $info),
        ]);
    }

    #[Route('/send', name: 'app_admin_association_dunning_send', methods: ['POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function send(Request $request): Response
    {
        $organization = $this->organization();
        $this->requireToken($request, 'association_dunning_send');
        $posted = array_values($request->request->all('payers'));
        $payers = array_map(intval(...), $posted);
        $counts = $this->dunning->send($organization, $payers, $this->actor());
        $this->addFlash('success', $this->translator->trans('association_admin_dunning.flash_sent', [
            '%mailed%' => $counts['mailed'],
            '%letters%' => $counts['letters'],
        ]));

        return $this->redirectToRoute('app_admin_association_dunning');
    }
}
