<?php declare(strict_types=1);

namespace Plugin\Association\Controller\Admin;

use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\Actions\AdminTopActionButton;
use App\Admin\Top\Actions\AdminTopActionDropdown;
use App\Admin\Top\Actions\AdminTopActionDropdownOption;
use App\Admin\Top\Actions\AdminTopActionForm;
use App\Admin\Top\AdminTop;
use App\Admin\Top\Infos\AdminTopInfoHtml;
use App\Entity\User;
use DateTimeImmutable;
use Plugin\Association\Entity\Assembly;
use Plugin\Association\Entity\Body;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Motion;
use Plugin\Association\Entity\MotionChannel;
use Plugin\Association\Entity\MotionKind;
use Plugin\Association\Entity\MotionState;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Form\MotionType;
use Plugin\Association\Form\RecordMotionType;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Service\AssemblyService;
use Plugin\Association\Service\MotionService;
use Plugin\Association\Service\OrganizationService;
use Plugin\Association\Service\RegisterService;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/association/motions')]
#[IsGranted(RegisterChecker::READ_ATTRIBUTE)]
final class MotionController extends AbstractTabController implements AdminNavigationInterface, AdminTabsInterface
{
    public const string FILTER_INBOX = 'inbox';

    public function __construct(
        TranslatorInterface $translator,
        private readonly OrganizationService $organizations,
        private readonly MotionService $motions,
        private readonly AssemblyService $assemblies,
        private readonly RegisterService $register,
    ) {
        parent::__construct($translator, 'motions');
    }

    #[Route('', name: 'app_admin_association_motions', methods: ['GET'])]
    public function list(Request $request): Response
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return $this->redirectToRoute('app_admin_association_organization');
        }

        $all = $this->motions->all($organization);
        $state = MotionState::tryFrom((string) $request->query->get('state'));
        $assembly = (string) $request->query->get('assembly');
        $motions = $this->filtered($all, $state, $assembly);

        return $this->render('@Association/admin/motions/list.html.twig', [
            'active' => $this->active(),
            'motions' => $motions,
            'adminTabs' => $this->getTabs(),
            'adminTop' => $this->listTop($organization, $all, $motions, $state, $assembly),
        ]);
    }

    #[Route('/new', name: 'app_admin_association_motions_new', methods: ['GET', 'POST'])]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function new(Request $request): Response
    {
        $organization = $this->requireOrganization();
        $form = $this->createForm(
            RecordMotionType::class,
            ['receivedOn' => $this->register->today(), 'assembly' => $this->assemblies->nextConvened($organization)],
            [
                'members' => $this->register->current($organization),
                'assemblies' => $this->motions->admissionChoices($organization),
            ],
        );
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $motion = $this->record($form);
            if ($motion instanceof Motion) {
                return $this->redirectToShow($motion);
            }
            $form->addError(new FormError($motion->trans($this->translator)));
        }

        $title = htmlspecialchars($this->translator->trans('association_admin_motions.page_title_new'));
        $top = new AdminTop(info: [new AdminTopInfoHtml(sprintf('<strong>%s</strong>', $title))], actions: [$this->back()]);
        $status = $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK;

        return $this->render(
            '@Association/admin/motions/new.html.twig',
            [
                'active' => $this->active(),
                'form' => $form,
                'adminTabs' => $this->getTabs(),
                'adminTop' => $top,
            ],
            new Response(status: $status),
        );
    }

    #[Route('/{id}', name: 'app_admin_association_motions_show', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function show(Request $request, int $id): Response
    {
        $motion = $this->requireMotion($id);
        $editable = $this->mayManage($request) && $this->motions->mayEdit($motion);
        $form = $editable ? $this->editForm($motion) : null;
        if ($form !== null) {
            $form->handleRequest($request);
            if ($form->isSubmitted() && $form->isValid()) {
                /** @var array{kind: MotionKind, title: string, wording: string, reasoning: ?string} $data */
                $data = $form->getData();
                $this->motions->update($motion, $data['kind'], $data['title'], $data['wording'], $data['reasoning'], $this->requireActor());

                return $this->redirectToShow($motion);
            }
        }

        $assembly = $motion->getAssembly();
        $submitted = $form !== null && $form->isSubmitted();

        return $this->render(
            '@Association/admin/motions/show.html.twig',
            [
                'active' => $this->active(),
                'motion' => $motion,
                'form' => $form,
                'timely' => $this->motions->isTimely($motion),
                'lastDay' => $assembly === null ? null : $this->motions->lastMotionDay($assembly),
                'choices' => $motion->isReceived() ? $this->motions->admissionChoices($motion->getOrganization()) : [],
                'adminTabs' => $this->getTabs(),
                'adminTop' => $this->showTop($motion),
            ],
            new Response(status: $submitted ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK),
        );
    }

    #[Route('/{id}/admit', name: 'app_admin_association_motions_admit', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function admit(Request $request, int $id): Response
    {
        $motion = $this->requireMotion($id);
        $this->requireToken($request, 'association_motions_admit' . $id);
        $assembly = $this->assemblies->find($motion->getOrganization(), $request->request->getInt('assembly'));
        $refusal = $assembly === null
            ? new TranslatableMessage('association_admin_motions.refusal_assembly_closed')
            : $this->motions->admit($motion, $assembly, $this->requireActor());
        if ($refusal !== null) {
            $this->addFlash('error', $refusal->trans($this->translator));
        }

        return $this->redirectToShow($motion);
    }

    #[Route('/{id}/refuse', name: 'app_admin_association_motions_refuse', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function refuse(Request $request, int $id): Response
    {
        $motion = $this->requireMotion($id);
        $this->requireToken($request, 'association_motions_refuse' . $id);
        $refusal = $this->motions->refuse($motion, (string) $request->request->get('reason'), $this->requireActor());
        if ($refusal !== null) {
            $this->addFlash('error', $refusal->trans($this->translator));
        }

        return $this->redirectToShow($motion);
    }

    #[Route('/{id}/carry', name: 'app_admin_association_motions_carry', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function carry(Request $request, int $id): Response
    {
        $motion = $this->requireMotion($id);
        $this->requireToken($request, 'association_motions_carry' . $id);
        $this->motions->carry($motion, $this->requireActor());

        return $this->redirectToShow($motion);
    }

    #[Route('/{id}/withdraw', name: 'app_admin_association_motions_withdraw', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function withdraw(Request $request, int $id): Response
    {
        $motion = $this->requireMotion($id);
        $this->requireToken($request, 'association_motions_withdraw' . $id);
        $this->motions->withdraw($motion, $this->requireActor());

        return $this->redirectToShow($motion);
    }

    private function record(FormInterface $form): Motion|TranslatableMessage
    {
        /** @var array{member: Member, assembly: ?Assembly, channel: MotionChannel, receivedOn: DateTimeImmutable, kind: MotionKind, urgent: bool, title: string, wording: string, reasoning: ?string} $data */
        $data = $form->getData();

        return $this->motions->record(
            member: $data['member'],
            actor: $this->requireActor(),
            assembly: $data['assembly'],
            kind: $data['kind'],
            channel: $data['channel'],
            receivedOn: $data['receivedOn'],
            title: $data['title'],
            wording: $data['wording'],
            reasoning: $data['reasoning'],
            urgent: $data['urgent'],
        );
    }

    private function editForm(Motion $motion): FormInterface
    {
        return $this->createForm(
            MotionType::class,
            [
                'kind' => $motion->getKind(),
                'title' => $motion->getTitle(),
                'wording' => $motion->getWording(),
                'reasoning' => $motion->getReasoning(),
            ],
            ['csrf_token_id' => 'association_motions_edit' . $motion->getId(), 'label_namespace' => 'association_admin_motions'],
        );
    }

    /**
     * @param list<Motion> $motions
     * @return list<Motion>
     */
    private function filtered(array $motions, ?MotionState $state, string $assembly): array
    {
        $filtered = [];
        foreach ($motions as $motion) {
            if ($this->matches($motion, $state, $assembly)) {
                $filtered[] = $motion;
            }
        }

        return $filtered;
    }

    private function matches(Motion $motion, ?MotionState $state, string $assembly): bool
    {
        if ($state !== null && $motion->getState() !== $state) {
            return false;
        }
        if ($assembly === '') {
            return true;
        }
        $assemblyId = $motion->getAssembly()?->getId();
        if ($assembly === self::FILTER_INBOX) {
            return $assemblyId === null;
        }

        return (string) $assemblyId === $assembly;
    }

    /**
     * @param list<Motion> $all
     * @param list<Motion> $shown
     */
    private function listTop(Organization $organization, array $all, array $shown, ?MotionState $state, string $assembly): AdminTop
    {
        $summary = htmlspecialchars($this->translator->trans('association_admin_motions.summary_total'));
        $info = [new AdminTopInfoHtml(sprintf('<strong>%d</strong>&nbsp;%s', count($all), $summary))];
        if ($state !== null || $assembly !== '') {
            $filtered = htmlspecialchars($this->translator->trans('association_admin_motions.summary_filtered'));
            $info[] = new AdminTopInfoHtml(sprintf('<strong>%d</strong>&nbsp;%s', count($shown), $filtered));
        }
        $inbox = $this->motions->inboxCount($organization);
        if ($inbox > 0) {
            $label = htmlspecialchars($this->translator->trans('association_admin_motions.tag_inbox_count', ['%count%' => $inbox]));
            $info[] = new AdminTopInfoHtml(sprintf('<span class="tag is-warning">%s</span>', $label));
        }

        return new AdminTop(info: $info, actions: [$this->stateFilter($all, $state, $assembly), $this->assemblyFilter($organization, $all, $state, $assembly)]);
    }

    /**
     * @param list<Motion> $all
     */
    private function stateFilter(array $all, ?MotionState $state, string $assembly): AdminTopActionDropdown
    {
        $options = [
            new AdminTopActionDropdownOption(
                label: $this->translator->trans('association_admin_motions.filter_all'),
                target: $this->listUrl(null, $assembly),
                isActive: $state === null,
            ),
        ];
        foreach (MotionState::cases() as $case) {
            $options[] = new AdminTopActionDropdownOption(
                label: $this->translator->trans($case->label()),
                target: $this->listUrl($case, $assembly),
                isActive: $state === $case,
                count: count($this->filtered($all, $case, $assembly)),
            );
        }
        $current = $state === null ? 'association_admin_motions.filter_all' : $state->label();

        return new AdminTopActionDropdown(
            label: $this->translator->trans('association_admin_motions.state_filter_label', ['%state%' => $this->translator->trans($current)]),
            options: $options,
            icon: 'filter',
        );
    }

    /**
     * @param list<Motion> $all
     */
    private function assemblyFilter(Organization $organization, array $all, ?MotionState $state, string $assembly): AdminTopActionDropdown
    {
        $options = [
            new AdminTopActionDropdownOption(
                label: $this->translator->trans('association_admin_motions.filter_all'),
                target: $this->listUrl($state, ''),
                isActive: $assembly === '',
            ),
            new AdminTopActionDropdownOption(
                label: $this->translator->trans('association_admin_motions.filter_inbox'),
                target: $this->listUrl($state, self::FILTER_INBOX),
                isActive: $assembly === self::FILTER_INBOX,
                count: count($this->filtered($all, $state, self::FILTER_INBOX)),
            ),
        ];
        $current = $this->translator->trans(
            $assembly === self::FILTER_INBOX ? 'association_admin_motions.filter_inbox' : 'association_admin_motions.filter_all',
        );
        foreach ($this->assemblies->all($organization, Body::Members) as $choice) {
            $id = (string) $choice->getId();
            if ($id === $assembly) {
                $current = $choice->getTitle();
            }
            $options[] = new AdminTopActionDropdownOption(
                label: $choice->getTitle(),
                target: $this->listUrl($state, $id),
                isActive: $id === $assembly,
                count: count($this->filtered($all, $state, $id)),
            );
        }

        return new AdminTopActionDropdown(
            label: $this->translator->trans('association_admin_motions.assembly_filter_label', ['%assembly%' => $current]),
            options: $options,
            icon: 'filter',
        );
    }

    private function listUrl(?MotionState $state, string $assembly): string
    {
        $query = [];
        if ($state !== null) {
            $query['state'] = $state->value;
        }
        if ($assembly !== '') {
            $query['assembly'] = $assembly;
        }

        return $this->generateUrl('app_admin_association_motions', $query);
    }

    private function showTop(Motion $motion): AdminTop
    {
        $id = (int) $motion->getId();
        $title = htmlspecialchars($this->translator->trans('association_admin_motions.page_title', ['%number%' => $motion->getNumber()]));
        $state = $motion->getState();
        $stateLabel = htmlspecialchars($this->translator->trans($state->label()));
        $info = [new AdminTopInfoHtml(sprintf('<strong>%s</strong> <span class="tag is-medium %s">%s</span>', $title, $state->tagVariant(), $stateLabel))];

        $actions = [];
        $mayManage = $this->isGranted(RegisterChecker::ATTRIBUTE);
        if ($mayManage && $motion->isReceived() && $motion->getAssembly() !== null) {
            $actions[] = new AdminTopActionForm(
                label: $this->translator->trans('association_admin_motions.button_carry'),
                target: $this->generateUrl('app_admin_association_motions_carry', ['id' => $id]),
                csrfTokenId: 'association_motions_carry' . $id,
                icon: 'share',
                variant: 'is-warning',
            );
        }
        if ($mayManage && $this->motions->mayWithdraw($motion)) {
            $actions[] = new AdminTopActionForm(
                label: $this->translator->trans('association_admin_motions.button_withdraw'),
                target: $this->generateUrl('app_admin_association_motions_withdraw', ['id' => $id]),
                csrfTokenId: 'association_motions_withdraw' . $id,
                icon: 'rotate-left',
                variant: 'is-danger',
                confirm: $this->translator->trans('association_admin_motions.confirm_withdraw'),
            );
        }
        $actions[] = $this->back();

        return new AdminTop(info: $info, actions: $actions);
    }

    private function back(): AdminTopActionButton
    {
        return new AdminTopActionButton(
            label: $this->translator->trans('global.button_back'),
            target: $this->generateUrl('app_admin_association_motions'),
            icon: 'arrow-left',
        );
    }

    private function requireToken(Request $request, string $id): void
    {
        if (!$this->isCsrfTokenValid($id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }

    private function redirectToShow(Motion $motion): Response
    {
        return $this->redirectToRoute('app_admin_association_motions_show', ['id' => $motion->getId()]);
    }

    private function requireOrganization(): Organization
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            throw $this->createNotFoundException('No association in this scope.');
        }

        return $organization;
    }

    private function requireMotion(int $id): Motion
    {
        $motion = $this->motions->find($this->requireOrganization(), $id);
        if ($motion === null) {
            throw $this->createNotFoundException('Motion not found in the current association.');
        }

        return $motion;
    }

    private function requireActor(): User
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException('Login required.');
        }

        return $user;
    }
}
