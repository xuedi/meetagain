<?php declare(strict_types=1);

namespace Plugin\Association\Controller\Admin;

use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\Actions\AdminTopActionButton;
use App\Admin\Top\AdminTop;
use App\Admin\Top\Infos\AdminTopInfoHtml;
use Plugin\Association\Entity\Bylaws;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Form\BylawsType;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Service\BylawsService;
use Plugin\Association\Service\OrganizationService;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/association/bylaws')]
#[IsGranted(RegisterChecker::READ_ATTRIBUTE)]
final class BylawsController extends AbstractTabController implements AdminNavigationInterface, AdminTabsInterface
{
    public function __construct(
        TranslatorInterface $translator,
        private readonly OrganizationService $organizations,
        private readonly BylawsService $bylaws,
        private readonly BylawsType $bylawsType,
        private readonly ClockInterface $clock,
    ) {
        parent::__construct($translator, 'bylaws');
    }

    #[Route('', name: 'app_admin_association_bylaws')]
    public function list(): Response
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return $this->redirectToRoute('app_admin_association_organization');
        }

        $versions = $this->bylaws->versions($organization);
        $inForce = $this->bylaws->inForceOn($organization, $this->clock->now());
        $parameters = [];
        foreach ($versions as $version) {
            $parameters[(int) $version->getId()] = $this->bylaws->parametersOf($version);
        }
        $top = $this->listTop(count($versions));

        return $this->render('@Association/admin/bylaws/list.html.twig', [
            'active' => $this->active(),
            'versions' => $versions,
            'parameters' => $parameters,
            'inForceId' => $inForce?->getId(),
            'adminTabs' => $this->getTabs(),
            'adminTop' => $top,
        ]);
    }

    #[Route('/new', name: 'app_admin_association_bylaws_new', methods: ['GET', 'POST'])]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function new(Request $request): Response
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return $this->redirectToRoute('app_admin_association_organization');
        }

        return $this->form($request, $organization, $this->bylaws->draft($organization));
    }

    #[Route('/{id}/edit', name: 'app_admin_association_bylaws_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, int $id): Response
    {
        $organization = $this->organizations->current();
        $version = $organization === null ? null : $this->bylaws->find($organization, $id);
        if ($organization === null || $version === null) {
            throw $this->createNotFoundException('Bylaws not found in the current association.');
        }

        return $this->form($request, $organization, $version);
    }

    private function listTop(int $versionCount): AdminTop
    {
        $summary = htmlspecialchars($this->translator->trans('association_admin_bylaws.summary_total'));
        $info = [new AdminTopInfoHtml(sprintf('<strong>%d</strong>&nbsp;%s', $versionCount, $summary))];

        $actions = [];
        if ($this->isGranted(RegisterChecker::ATTRIBUTE)) {
            $actions[] = new AdminTopActionButton(
                label: $this->translator->trans('association_admin_bylaws.button_new'),
                target: $this->generateUrl('app_admin_association_bylaws_new'),
                icon: 'plus',
            );
        }

        return new AdminTop(info: $info, actions: $actions);
    }

    private function form(Request $request, Organization $organization, Bylaws $version): Response
    {
        $form = $this->createForm(BylawsType::class, $version, [
            'parameters' => $this->bylaws->parametersOf($version),
            'disabled' => !$this->mayManage($request),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $parameters = $this->bylawsType->read($form);
            $violations = $this->bylaws->violations($organization, $parameters);
            foreach ($violations as $violation) {
                $form->addError(new FormError($violation->trans($this->translator)));
            }
            if ($violations === []) {
                $version->setParameters($parameters);
                $this->bylaws->save($version);

                return $this->redirectToRoute('app_admin_association_bylaws_edit', ['id' => $version->getId()]);
            }
        }

        $title = $version->getId() === null ? $this->translator->trans('association_admin_bylaws.page_title_new') : $version->getLabel();
        $info = [new AdminTopInfoHtml(sprintf('<strong>%s</strong>', htmlspecialchars($title)))];
        $actions = [new AdminTopActionButton(
            label: $this->translator->trans('global.button_back'),
            target: $this->generateUrl('app_admin_association_bylaws'),
            icon: 'arrow-left',
        )];

        return $this->render('@Association/admin/bylaws/edit.html.twig', [
            'active' => $this->active(),
            'form' => $form,
            'rulebook' => $this->bylaws->rulebook($organization)->getLabel(),
            'adminTabs' => $this->getTabs(),
            'adminTop' => new AdminTop(info: $info, actions: $actions),
        ]);
    }
}
