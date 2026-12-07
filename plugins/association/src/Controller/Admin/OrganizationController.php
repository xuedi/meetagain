<?php declare(strict_types=1);

namespace Plugin\Association\Controller\Admin;

use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\AdminTop;
use App\Admin\Top\Infos\AdminTopInfoHtml;
use App\Admin\Top\Infos\AdminTopInfoText;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Form\OrganizationType;
use Plugin\Association\Jurisdiction\Registry;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Service\OrganizationService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/association/organization')]
#[IsGranted(RegisterChecker::READ_ATTRIBUTE)]
final class OrganizationController extends AbstractTabController implements AdminNavigationInterface, AdminTabsInterface
{
    public function __construct(
        TranslatorInterface $translator,
        private readonly OrganizationService $organizations,
        private readonly Registry $rulebooks,
    ) {
        parent::__construct($translator, 'organization');
    }

    #[Route('', name: 'app_admin_association_organization', methods: ['GET', 'POST'])]
    public function edit(Request $request): Response
    {
        $organization = $this->organizations->currentOrNew();

        $form = $this->createForm(OrganizationType::class, $organization, ['disabled' => !$this->mayManage($request)]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->organizations->save($organization);

            return $this->redirectToRoute('app_admin_association_organization');
        }

        return $this->render('@Association/admin/organization/edit.html.twig', [
            'active' => $this->active(),
            'form' => $form,
            'adminTabs' => $this->getTabs(),
            'adminTop' => $this->top($organization),
        ]);
    }

    private function top(Organization $organization): AdminTop
    {
        if ($organization->getId() === null) {
            return new AdminTop(info: [new AdminTopInfoText($this->translator->trans('association_admin_organization.info_not_set_up'))]);
        }

        $state = $organization->isRegistered()
            ? sprintf(
                '<span class="tag is-success is-medium">%s</span>',
                htmlspecialchars($this->translator->trans('association_admin_organization.tag_registered')),
            )
            : sprintf(
                '<span class="tag is-light is-medium">%s</span>',
                htmlspecialchars($this->translator->trans('association_admin_organization.tag_unregistered')),
            );

        $name = htmlspecialchars($organization->getName());
        $info = [
            new AdminTopInfoHtml(sprintf('<strong>%s</strong>', $name)),
            new AdminTopInfoHtml($state),
        ];
        if (!$this->rulebooks->isKnown($organization->getJurisdiction())) {
            $info[] = new AdminTopInfoHtml(sprintf(
                '<span class="tag is-warning is-medium">%s</span>',
                htmlspecialchars($this->translator->trans('association_admin_organization.tag_unknown_jurisdiction')),
            ));
        }

        return new AdminTop(info: $info);
    }
}
