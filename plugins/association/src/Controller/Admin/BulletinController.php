<?php declare(strict_types=1);

namespace Plugin\Association\Controller\Admin;

use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\Actions\AdminTopActionButton;
use App\Admin\Top\AdminTop;
use App\Admin\Top\Infos\AdminTopInfoHtml;
use App\Entity\User;
use Plugin\Association\Entity\Bulletin;
use Plugin\Association\Entity\BulletinKind;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Service\BulletinService;
use Plugin\Association\Service\OrganizationService;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/association/bulletins')]
#[IsGranted(RegisterChecker::READ_ATTRIBUTE)]
final class BulletinController extends AbstractTabController implements AdminNavigationInterface, AdminTabsInterface
{
    public function __construct(
        TranslatorInterface $translator,
        private readonly OrganizationService $organizations,
        private readonly BulletinService $bulletins,
    ) {
        parent::__construct($translator, 'bulletins');
    }

    #[Route('', name: 'app_admin_association_bulletins')]
    public function list(): Response
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return $this->redirectToRoute('app_admin_association_organization');
        }

        $bulletins = $this->bulletins->all($organization);

        return $this->render('@Association/admin/bulletins/list.html.twig', [
            'active' => $this->active(),
            'bulletins' => $bulletins,
            'adminTabs' => $this->getTabs(),
            'adminTop' => $this->listTop(count($bulletins)),
        ]);
    }

    #[Route('/new', name: 'app_admin_association_bulletins_new', methods: ['GET', 'POST'])]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function new(Request $request): Response
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return $this->redirectToRoute('app_admin_association_organization');
        }

        return $this->form($request, $this->bulletins->draft($organization, $this->actor()));
    }

    #[Route('/{id}/edit', name: 'app_admin_association_bulletins_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, int $id): Response
    {
        return $this->form($request, $this->requireBulletin($id));
    }

    #[Route('/{id}/delete', name: 'app_admin_association_bulletins_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function delete(Request $request, int $id): Response
    {
        $bulletin = $this->requireBulletin($id);
        if (!$this->isCsrfTokenValid('association_bulletins_delete' . $id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $this->bulletins->delete($bulletin, $this->actor());

        return $this->redirectToRoute('app_admin_association_bulletins');
    }

    private function listTop(int $count): AdminTop
    {
        $summary = htmlspecialchars($this->translator->trans('association_admin_bulletins.summary_total'));
        $info = [new AdminTopInfoHtml(sprintf('<strong>%d</strong>&nbsp;%s', $count, $summary))];

        $actions = [];
        if ($this->isGranted(RegisterChecker::ATTRIBUTE)) {
            $actions[] = new AdminTopActionButton(
                label: $this->translator->trans('association_admin_bulletins.button_new'),
                target: $this->generateUrl('app_admin_association_bulletins_new'),
                icon: 'plus',
            );
        }

        return new AdminTop(info: $info, actions: $actions);
    }

    private function form(Request $request, Bulletin $bulletin): Response
    {
        $form = $this->buildForm($bulletin, $this->mayManage($request));
        $form->handleRequest($request);

        if ($form->isSubmitted() && $bulletin->isMeetingReport() && $bulletin->getHeldOn() === null) {
            $form->get('heldOn')->addError(new FormError($this->translator->trans('association_admin_bulletins.violation_held_on_missing')));
        }
        if ($form->isSubmitted() && $form->isValid()) {
            $this->bulletins->save($bulletin, $this->actor());

            return $this->redirectToRoute('app_admin_association_bulletins_edit', ['id' => $bulletin->getId()]);
        }

        $title = $bulletin->getId() === null ? $this->translator->trans('association_admin_bulletins.page_title_new') : $bulletin->getTitle();
        $info = [new AdminTopInfoHtml(sprintf('<strong>%s</strong>', htmlspecialchars($title)))];
        $actions = [new AdminTopActionButton(
            label: $this->translator->trans('global.button_back'),
            target: $this->generateUrl('app_admin_association_bulletins'),
            icon: 'arrow-left',
        )];

        return $this->render('@Association/admin/bulletins/edit.html.twig', [
            'active' => $this->active(),
            'form' => $form,
            'adminTabs' => $this->getTabs(),
            'adminTop' => new AdminTop(info: $info, actions: $actions),
        ]);
    }

    private function buildForm(Bulletin $bulletin, bool $mayManage): FormInterface
    {
        $date = [
            'widget' => 'single_text',
            'input' => 'datetime_immutable',
            'html5' => false,
            'format' => 'yyyy-MM-dd',
        ];

        return $this
            ->createFormBuilder($bulletin, ['data_class' => Bulletin::class, 'disabled' => !$mayManage])
            ->add('kind', EnumType::class, [
                'label' => 'association_admin_bulletins.field_kind',
                'class' => BulletinKind::class,
                'choice_label' => static fn(BulletinKind $kind): string => $kind->label(),
            ])
            ->add('heldOn', DateType::class, [
                ...$date,
                'label' => 'association_admin_bulletins.field_held_on',
                'help' => 'association_admin_bulletins.help_held_on',
                'required' => false,
            ])
            ->add('title', TextType::class, [
                'label' => 'association_admin_bulletins.field_title',
                'constraints' => [new NotBlank(), new Length(max: 191)],
            ])
            ->add('body', TextareaType::class, [
                'label' => 'association_admin_bulletins.field_body',
                'help' => 'association_admin_bulletins.help_body',
                'attr' => ['rows' => 12],
                'constraints' => [new NotBlank(), new Length(max: 20000)],
            ])
            ->add('publishedOn', DateType::class, [
                ...$date,
                'label' => 'association_admin_bulletins.field_published_on',
                'help' => 'association_admin_bulletins.help_published_on',
                'constraints' => [new NotBlank()],
            ])
            ->getForm();
    }

    private function requireBulletin(int $id): Bulletin
    {
        $organization = $this->organizations->current();
        $bulletin = $organization instanceof Organization ? $this->bulletins->find($organization, $id) : null;
        if ($bulletin === null) {
            throw $this->createNotFoundException('Bulletin not found in the current association.');
        }

        return $bulletin;
    }

    private function actor(): ?User
    {
        $user = $this->getUser();

        return $user instanceof User ? $user : null;
    }
}
