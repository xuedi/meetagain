<?php declare(strict_types=1);

namespace Plugin\Association\Controller\Admin;

use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\Actions\AdminTopActionButton;
use App\Admin\Top\AdminTop;
use App\Admin\Top\Infos\AdminTopInfoHtml;
use Plugin\Association\Entity\MembershipType;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Service\MembershipTypeService;
use Plugin\Association\Service\OrganizationService;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/association/types')]
#[IsGranted(RegisterChecker::READ_ATTRIBUTE)]
final class MembershipTypeController extends AbstractTabController implements AdminNavigationInterface, AdminTabsInterface
{
    public function __construct(
        TranslatorInterface $translator,
        private readonly OrganizationService $organizations,
        private readonly MembershipTypeService $types,
    ) {
        parent::__construct($translator, 'types');
    }

    #[Route('', name: 'app_admin_association_types')]
    public function list(): Response
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return $this->redirectToRoute('app_admin_association_organization');
        }

        $types = $this->types->all($organization);
        $counts = $this->types->memberCounts($organization);
        $top = $this->listTop(count($types));

        return $this->render('@Association/admin/types/list.html.twig', [
            'active' => $this->active(),
            'types' => $types,
            'counts' => $counts,
            'adminTabs' => $this->getTabs(),
            'adminTop' => $top,
        ]);
    }

    #[Route('/new', name: 'app_admin_association_types_new', methods: ['GET', 'POST'])]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function new(Request $request): Response
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return $this->redirectToRoute('app_admin_association_organization');
        }

        return $this->form($request, $this->types->draft($organization));
    }

    #[Route('/{id}/edit', name: 'app_admin_association_types_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, int $id): Response
    {
        return $this->form($request, $this->requireType($id));
    }

    #[Route('/{id}/delete', name: 'app_admin_association_types_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function delete(Request $request, int $id): Response
    {
        $type = $this->requireType($id);
        if (!$this->isCsrfTokenValid('association_types_delete' . $id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        if (!$this->types->delete($type)) {
            $this->addFlash('error', $this->translator->trans('association_admin_types.flash_in_use'));
        }

        return $this->redirectToRoute('app_admin_association_types');
    }

    private function listTop(int $typeCount): AdminTop
    {
        $summary = htmlspecialchars($this->translator->trans('association_admin_types.summary_total'));
        $info = [new AdminTopInfoHtml(sprintf('<strong>%d</strong>&nbsp;%s', $typeCount, $summary))];

        $actions = [];
        if ($this->isGranted(RegisterChecker::ATTRIBUTE)) {
            $actions[] = new AdminTopActionButton(
                label: $this->translator->trans('association_admin_types.button_new'),
                target: $this->generateUrl('app_admin_association_types_new'),
                icon: 'plus',
            );
        }

        return new AdminTop(info: $info, actions: $actions);
    }

    private function form(Request $request, MembershipType $type): Response
    {
        $form = $this->buildForm($type, $this->mayManage($request));
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->types->save($type);

            return $this->redirectToRoute('app_admin_association_types_edit', ['id' => $type->getId()]);
        }

        $title = $type->getId() === null ? $this->translator->trans('association_admin_types.page_title_new') : $type->getName();
        $info = [new AdminTopInfoHtml(sprintf('<strong>%s</strong>', htmlspecialchars($title)))];
        $actions = [new AdminTopActionButton(
            label: $this->translator->trans('global.button_back'),
            target: $this->generateUrl('app_admin_association_types'),
            icon: 'arrow-left',
        )];

        return $this->render('@Association/admin/types/edit.html.twig', [
            'active' => $this->active(),
            'form' => $form,
            'adminTabs' => $this->getTabs(),
            'adminTop' => new AdminTop(info: $info, actions: $actions),
        ]);
    }

    private function buildForm(MembershipType $type, bool $mayManage): FormInterface
    {
        return $this
            ->createFormBuilder($type, ['data_class' => MembershipType::class, 'disabled' => !$mayManage])
            ->add('name', TextType::class, [
                'label' => 'association_admin_types.field_name',
                'constraints' => [new NotBlank(), new Length(max: 191)],
            ])
            ->add('votingRight', CheckboxType::class, [
                'label' => 'association_admin_types.field_voting_right',
                'help' => 'association_admin_types.help_voting_right',
                'required' => false,
            ])
            ->add('archived', CheckboxType::class, [
                'label' => 'association_admin_types.field_archived',
                'help' => 'association_admin_types.help_archived',
                'required' => false,
            ])
            ->getForm();
    }

    private function requireType(int $id): MembershipType
    {
        $organization = $this->organizations->current();
        $type = $organization instanceof Organization ? $this->types->find($organization, $id) : null;
        if ($type === null) {
            throw $this->createNotFoundException('Membership type not found in the current association.');
        }

        return $type;
    }
}
