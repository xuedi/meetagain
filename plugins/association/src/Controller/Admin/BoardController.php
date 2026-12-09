<?php declare(strict_types=1);

namespace Plugin\Association\Controller\Admin;

use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\Actions\AdminTopActionButton;
use App\Admin\Top\AdminTop;
use App\Admin\Top\Infos\AdminTopInfoHtml;
use Plugin\Association\Entity\Body;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Service\AssemblyService;
use Plugin\Association\Service\OrganizationService;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/association/board')]
#[IsGranted(RegisterChecker::READ_ATTRIBUTE)]
final class BoardController extends AbstractTabController implements AdminNavigationInterface, AdminTabsInterface
{
    public function __construct(
        TranslatorInterface $translator,
        private readonly OrganizationService $organizations,
        private readonly AssemblyService $assemblies,
    ) {
        parent::__construct($translator, 'board');
    }

    #[Route('', name: 'app_admin_association_board', methods: ['GET'])]
    public function list(): Response
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return $this->redirectToRoute('app_admin_association_organization');
        }

        $assemblies = $this->assemblies->all($organization, Body::Board);
        $summary = htmlspecialchars($this->translator->trans('association_admin_assemblies.summary_board'));
        $actions = [];
        if ($this->isGranted(RegisterChecker::ATTRIBUTE)) {
            $actions[] = new AdminTopActionButton(
                label: $this->translator->trans('association_admin_assemblies.button_new_board'),
                target: $this->generateUrl('app_admin_association_assemblies_new', ['body' => Body::Board->value]),
                icon: 'plus',
            );
        }

        return $this->render('@Association/admin/assemblies/list.html.twig', [
            'active' => $this->active(),
            'assemblies' => $assemblies,
            'body' => Body::Board,
            'metDemands' => [],
            'now' => $this->assemblies->now(),
            'adminTabs' => $this->getTabs(),
            'adminTop' => new AdminTop(info: [new AdminTopInfoHtml(sprintf('<strong>%d</strong>&nbsp;%s', count($assemblies), $summary))], actions: $actions),
        ]);
    }
}
