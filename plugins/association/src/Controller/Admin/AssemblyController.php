<?php declare(strict_types=1);

namespace Plugin\Association\Controller\Admin;

use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\Actions\AdminTopActionButton;
use App\Admin\Top\Actions\AdminTopActionForm;
use App\Admin\Top\AdminTop;
use App\Admin\Top\Infos\AdminTopInfoHtml;
use App\Entity\Event;
use App\Entity\User;
use DateTimeImmutable;
use Plugin\Association\Entity\Assembly;
use Plugin\Association\Entity\AssemblyForm;
use Plugin\Association\Entity\AssemblyState;
use Plugin\Association\Entity\Body;
use Plugin\Association\Entity\Demand;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\ResolutionKind;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Service\AssemblyService;
use Plugin\Association\Service\ConvocationService;
use Plugin\Association\Service\DemandService;
use Plugin\Association\Service\MotionService;
use Plugin\Association\Service\OrganizationService;
use Plugin\Association\Service\ResolutionService;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/association/assemblies')]
#[IsGranted(RegisterChecker::READ_ATTRIBUTE)]
final class AssemblyController extends AbstractTabController implements AdminNavigationInterface, AdminTabsInterface
{
    private const int TITLE_MAX = 191;
    private const int TEXT_MAX = 5000;

    public function __construct(
        TranslatorInterface $translator,
        private readonly OrganizationService $organizations,
        private readonly AssemblyService $assemblies,
        private readonly ConvocationService $convocations,
        private readonly MotionService $motions,
        private readonly ResolutionService $resolutions,
        private readonly DemandService $demands,
    ) {
        parent::__construct($translator, 'assemblies');
    }

    #[Route('', name: 'app_admin_association_assemblies')]
    public function list(): Response
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return $this->redirectToRoute('app_admin_association_organization');
        }

        $assemblies = $this->assemblies->all($organization, Body::Members);
        $summary = htmlspecialchars($this->translator->trans('association_admin_assemblies.summary_total'));
        $actions = [];
        if ($this->isGranted(RegisterChecker::ATTRIBUTE)) {
            $actions[] = new AdminTopActionButton(
                label: $this->translator->trans('association_admin_assemblies.button_new'),
                target: $this->generateUrl('app_admin_association_assemblies_new'),
                icon: 'plus',
            );
        }

        return $this->render('@Association/admin/assemblies/list.html.twig', [
            'active' => $this->active(),
            'assemblies' => $assemblies,
            'body' => Body::Members,
            'metDemands' => $this->metDemands($organization),
            'now' => $this->assemblies->now(),
            'adminTabs' => $this->getTabs(),
            'adminTop' => new AdminTop(info: [new AdminTopInfoHtml(sprintf('<strong>%d</strong>&nbsp;%s', count($assemblies), $summary))], actions: $actions),
        ]);
    }

    #[Route('/new', name: 'app_admin_association_assemblies_new', methods: ['GET', 'POST'])]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function new(Request $request): Response
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return $this->redirectToRoute('app_admin_association_organization');
        }

        $body = Body::tryFrom((string) $request->query->get('body')) ?? Body::Members;
        $assembly = $this->assemblies->draft($organization, $request->getLocale(), $body);
        $titleKey = $body === Body::Board ? 'association_admin_assemblies.default_title_board' : 'association_admin_assemblies.default_title';
        $assembly->setTitle($this->translator->trans($titleKey, ['%year%' => $this->assemblies->now()->format('Y')]));

        return $this->page($request, $organization, $assembly);
    }

    #[Route('/{id}', name: 'app_admin_association_assemblies_show', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function show(Request $request, int $id): Response
    {
        $organization = $this->requireOrganization();

        return $this->page($request, $organization, $this->requireAssembly($organization, $id));
    }

    #[Route('/{id}/delete', name: 'app_admin_association_assemblies_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function delete(Request $request, int $id): Response
    {
        $assembly = $this->requireAssembly($this->requireOrganization(), $id);
        $this->requireToken($request, 'association_assemblies_delete' . $id);
        $this->assemblies->delete($assembly, $this->actor());

        return $this->redirectToRoute($assembly->isBoard() ? 'app_admin_association_board' : 'app_admin_association_assemblies');
    }

    #[Route('/{id}/agenda', name: 'app_admin_association_assemblies_agenda_add', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function addAgendaItem(Request $request, int $id): Response
    {
        $assembly = $this->requireAssembly($this->requireOrganization(), $id);
        $this->requireToken($request, 'association_assemblies_agenda' . $id);
        $title = mb_substr(trim((string) $request->request->get('title')), 0, self::TITLE_MAX);
        $description = mb_substr(trim((string) $request->request->get('description')), 0, self::TEXT_MAX);
        if (!$this->assemblies->addAgendaItem($assembly, $title, $description)) {
            $this->addFlash('error', 'association_admin_assemblies.flash_agenda_refused');
        }

        return $this->redirectToShow($assembly);
    }

    #[Route(
        '/{id}/agenda/{item}/delete',
        name: 'app_admin_association_assemblies_agenda_delete',
        requirements: ['id' => '\d+', 'item' => '\d+'],
        methods: ['POST'],
    )]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function removeAgendaItem(Request $request, int $id, int $item): Response
    {
        $assembly = $this->requireAssembly($this->requireOrganization(), $id);
        $this->requireToken($request, 'association_assemblies_agenda_delete' . $item);
        $this->assemblies->removeAgendaItem($assembly, $item);

        return $this->redirectToShow($assembly);
    }

    #[Route(
        '/{id}/agenda/{item}/move',
        name: 'app_admin_association_assemblies_agenda_move',
        requirements: ['id' => '\d+', 'item' => '\d+'],
        methods: ['POST'],
    )]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function moveAgendaItem(Request $request, int $id, int $item): Response
    {
        $assembly = $this->requireAssembly($this->requireOrganization(), $id);
        $this->requireToken($request, 'association_assemblies_agenda_move' . $item);
        $offset = $request->request->get('direction') === 'up' ? -1 : 1;
        $this->assemblies->moveAgendaItem($assembly, $item, $offset);

        return $this->redirectToShow($assembly);
    }

    #[Route('/{id}/dispatch', name: 'app_admin_association_assemblies_dispatch', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function dispatch(Request $request, int $id): Response
    {
        $assembly = $this->requireAssembly($this->requireOrganization(), $id);
        $this->requireToken($request, 'association_assemblies_dispatch' . $id);
        $ticked = array_values($request->request->all('handover'));
        $handover = array_map(intval(...), $ticked);
        $refusals = $this->convocations->dispatch($assembly, $this->requireActor(), $handover, $request->request->getBoolean('confirm'));
        foreach ($refusals as $refusal) {
            $this->addFlash('error', $refusal->trans($this->translator));
        }
        if ($refusals === []) {
            $this->addFlash('success', 'association_admin_assemblies.flash_dispatched');
        }

        return $this->redirectToShow($assembly);
    }

    #[Route('/{id}/cancel', name: 'app_admin_association_assemblies_cancel', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function cancel(Request $request, int $id): Response
    {
        $assembly = $this->requireAssembly($this->requireOrganization(), $id);
        $this->requireToken($request, 'association_assemblies_cancel' . $id);
        if ($this->convocations->cancel($assembly, $this->requireActor())) {
            $this->addFlash('success', 'association_admin_assemblies.flash_cancelled');
        }

        return $this->redirectToShow($assembly);
    }

    #[Route('/{id}/letters', name: 'app_admin_association_assemblies_letters', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function letters(int $id): Response
    {
        $assembly = $this->requireAssembly($this->requireOrganization(), $id);
        $convocation = $assembly->getConvocation();
        if ($convocation === null) {
            throw $this->createNotFoundException('The assembly has not been convened.');
        }

        return $this->render('@Association/admin/assemblies/letters.html.twig', [
            'assembly' => $assembly,
            'convocation' => $convocation,
            'letters' => $this->convocations->letters($assembly),
        ]);
    }

    #[Route('/{id}/letters/posted', name: 'app_admin_association_assemblies_posted', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function posted(Request $request, int $id): Response
    {
        $assembly = $this->requireAssembly($this->requireOrganization(), $id);
        $this->requireToken($request, 'association_assemblies_posted' . $id);
        $date = $this->date($request->request->get('date'));
        if ($date === null || $this->convocations->markLettersPosted($assembly, $date, $this->requireActor()) === 0) {
            $this->addFlash('error', 'association_admin_assemblies.flash_date_refused');
        }

        return $this->redirectToShow($assembly);
    }

    #[Route(
        '/{id}/deliveries/{delivery}/handover',
        name: 'app_admin_association_assemblies_handover',
        requirements: ['id' => '\d+', 'delivery' => '\d+'],
        methods: ['POST'],
    )]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function handover(Request $request, int $id, int $delivery): Response
    {
        $assembly = $this->requireAssembly($this->requireOrganization(), $id);
        $this->requireToken($request, 'association_assemblies_handover' . $delivery);
        $row = $this->convocations->findDelivery($assembly, $delivery);
        if ($row === null) {
            throw $this->createNotFoundException('Delivery not found for this assembly.');
        }
        $date = $this->date($request->request->get('date'));
        $note = (string) $request->request->get('note');
        if ($date === null || !$this->convocations->recordHandover($row, $date, $note, $this->requireActor())) {
            $this->addFlash('error', 'association_admin_assemblies.flash_date_refused');
        }

        return $this->redirectToShow($assembly);
    }

    #[Route(
        '/{id}/latecomers/{member}',
        name: 'app_admin_association_assemblies_latecomer',
        requirements: ['id' => '\d+', 'member' => '\d+'],
        methods: ['POST'],
    )]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function inviteLatecomer(Request $request, int $id, int $member): Response
    {
        $assembly = $this->requireAssembly($this->requireOrganization(), $id);
        $this->requireToken($request, 'association_assemblies_latecomer' . $member);
        if (!$this->convocations->inviteLate($assembly, $member, $request->request->getBoolean('handover'), $this->requireActor())) {
            $this->addFlash('error', 'association_admin_assemblies.flash_latecomer_refused');
        }

        return $this->redirectToShow($assembly);
    }

    private function page(Request $request, Organization $organization, Assembly $assembly): Response
    {
        $mayManage = $this->mayManage($request);
        $form = $this->assemblyForm($organization, $assembly, $mayManage && $assembly->isDraft());
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->assemblies->save($assembly, $this->actor());

            return $this->redirectToShow($assembly);
        }

        $now = $this->assemblies->now();
        $draft = $assembly->isDraft() && $assembly->getId() !== null;
        $readiness = $draft ? $this->convocations->readiness($assembly, $this->actor()) : null;
        $deliveries = $assembly->getConvocation() === null ? [] : $this->convocations->deliveries($assembly);
        $late = $this->convocations->lateDeliveryIds($assembly);
        $latecomers = $this->convocations->latecomers($assembly);
        $eventMoved = $this->convocations->eventMoved($assembly);
        $isOpen = $this->convocations->isOpen($assembly);
        $top = $this->showTop($assembly, $now);
        $status = $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK;

        return $this->render(
            '@Association/admin/assemblies/show.html.twig',
            [
                'active' => $this->active(),
                'assembly' => $assembly,
                'state' => $assembly->stateAt($now),
                'form' => $form,
                'readiness' => $readiness,
                'deliveries' => $deliveries,
                'late' => $late,
                'latecomers' => $latecomers,
                'eventMoved' => $eventMoved,
                'isOpen' => $isOpen,
                'motions' => $assembly->getId() === null || !$assembly->isGeneralMeeting() ? [] : $this->motions->forAssembly($assembly),
                'inbox' => $this->motions->inboxCount($organization),
                'motionsLastDay' => $assembly->getId() === null ? null : $this->motions->lastMotionDay($assembly),
                'today' => $now->setTime(0, 0),
                'adminTabs' => $this->getTabs(),
                'adminTop' => $top,
            ],
            new Response(status: $status),
        );
    }

    /**
     * @return list<array{demand: Demand, metOn: ?DateTimeImmutable}>
     */
    private function metDemands(Organization $organization): array
    {
        $today = $this->demands->today();
        $met = [];
        foreach ($this->demands->metUnconvened($organization) as $demand) {
            $met[] = ['demand' => $demand, 'metOn' => $this->demands->counter($demand, $today)['metOn']];
        }

        return $met;
    }

    private function assemblyForm(Organization $organization, Assembly $assembly, bool $editable): FormInterface
    {
        $locale = $this->translator->getLocale();
        $builder = $this->createFormBuilder($assembly, ['data_class' => Assembly::class, 'disabled' => !$editable])->add('title', TextType::class, [
            'label' => 'association_admin_assemblies.field_title',
            'constraints' => [new NotBlank(), new Length(max: self::TITLE_MAX)],
        ]);
        if ($assembly->isBoard()) {
            $builder->add('startsAt', DateTimeType::class, [
                'label' => 'association_admin_assemblies.field_starts_at',
                'help' => 'association_admin_assemblies.help_starts_at',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
            ])->add('place', TextType::class, [
                'label' => 'association_admin_assemblies.field_place',
                'required' => false,
                'constraints' => [new Length(max: self::TITLE_MAX)],
            ]);
        } else {
            $builder->add('event', ChoiceType::class, [
                'label' => 'association_admin_assemblies.field_event',
                'help' => 'association_admin_assemblies.help_event',
                'required' => false,
                'choices' => $this->assemblies->eventChoices($organization, $assembly),
                'choice_value' => static fn(?Event $event): string => $event === null ? '' : (string) $event->getId(),
                'choice_label' => static fn(Event $event): string => sprintf('%s - %s', $event->getStart()->format('Y-m-d H:i'), $event->getTitle($locale)),
                'choice_translation_domain' => false,
                'placeholder' => 'association_admin_assemblies.placeholder_event',
            ]);
        }

        return $builder
            ->add('form', EnumType::class, [
                'label' => 'association_admin_assemblies.field_form',
                'help' => 'association_admin_assemblies.help_form',
                'class' => AssemblyForm::class,
                'choice_label' => static fn(AssemblyForm $form): string => $form->label(),
            ])
            ->add('accessInstructions', TextareaType::class, [
                'label' => 'association_admin_assemblies.field_access_instructions',
                'help' => 'association_admin_assemblies.help_access_instructions',
                'required' => false,
                'attr' => ['rows' => 4],
                'constraints' => [new Length(max: self::TEXT_MAX)],
            ])
            ->add('respondBy', DateType::class, [
                'label' => 'association_admin_assemblies.field_respond_by',
                'help' => 'association_admin_assemblies.help_respond_by',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
            ])
            ->add('circularKind', EnumType::class, [
                'label' => 'association_admin_assemblies.field_circular_kind',
                'class' => ResolutionKind::class,
                'choices' => $this->resolutions->circularKinds($assembly->getBody()),
                'choice_label' => static fn(ResolutionKind $kind): string => $kind->label(),
                'required' => false,
                'placeholder' => 'association_admin_assemblies.placeholder_kind',
            ])
            ->add('circularWording', TextareaType::class, [
                'label' => 'association_admin_assemblies.field_circular_wording',
                'help' => 'association_admin_assemblies.help_circular_wording',
                'required' => false,
                'attr' => ['rows' => 4],
                'constraints' => [new Length(max: self::TEXT_MAX)],
            ])
            ->add('locale', ChoiceType::class, [
                'label' => 'association_admin_assemblies.field_locale',
                'help' => 'association_admin_assemblies.help_locale',
                'choices' => $this->assemblies->localeChoices(),
                'choice_translation_domain' => false,
            ])
            ->getForm();
    }

    private function showTop(Assembly $assembly, DateTimeImmutable $now): AdminTop
    {
        $title = $assembly->getId() === null ? $this->translator->trans('association_admin_assemblies.page_title_new') : $assembly->getTitle();
        $state = $assembly->stateAt($now);
        $stateLabel = htmlspecialchars($this->translator->trans($state->label()));
        $bodyLabel = htmlspecialchars($this->translator->trans($assembly->getBody()->label()));
        $markup = sprintf(
            '<strong>%s</strong> <span class="tag is-medium is-light">%s</span> <span class="tag is-medium %s">%s</span>',
            htmlspecialchars($title),
            $bodyLabel,
            $state->tagVariant(),
            $stateLabel,
        );
        $info = [new AdminTopInfoHtml($markup)];

        $id = (int) $assembly->getId();
        $actions = [];
        if ($assembly->getMeeting() !== null || $assembly->getStoredState() === AssemblyState::Convened) {
            $actions[] = new AdminTopActionButton(
                label: $this->translator->trans(
                    $assembly->isCircular() ? 'association_admin_assemblies.button_replies' : 'association_admin_assemblies.button_meeting',
                ),
                target: $this->generateUrl('app_admin_association_meeting', ['id' => $id]),
                icon: 'gavel',
            );
        }
        if ($assembly->getConvocation() !== null) {
            $actions[] = new AdminTopActionButton(
                label: $this->translator->trans('association_admin_assemblies.button_letters'),
                target: $this->generateUrl('app_admin_association_assemblies_letters', ['id' => $id]),
                icon: 'print',
            );
        }
        $mayManage = $this->isGranted(RegisterChecker::ATTRIBUTE);
        if ($mayManage && $this->convocations->isOpen($assembly)) {
            $actions[] = new AdminTopActionForm(
                label: $this->translator->trans('association_admin_assemblies.button_cancel'),
                target: $this->generateUrl('app_admin_association_assemblies_cancel', ['id' => $id]),
                csrfTokenId: 'association_assemblies_cancel' . $id,
                icon: 'ban',
                variant: 'is-danger',
                confirm: $this->translator->trans('association_admin_assemblies.confirm_cancel'),
            );
        }
        if ($mayManage && $assembly->isDraft() && $assembly->getId() !== null) {
            $actions[] = new AdminTopActionForm(
                label: $this->translator->trans('global.button_delete'),
                target: $this->generateUrl('app_admin_association_assemblies_delete', ['id' => $id]),
                csrfTokenId: 'association_assemblies_delete' . $id,
                icon: 'trash',
                variant: 'is-danger',
                confirm: $this->translator->trans('association_admin_assemblies.confirm_delete'),
            );
        }
        $actions[] = new AdminTopActionButton(
            label: $this->translator->trans('global.button_back'),
            target: $this->generateUrl($assembly->isBoard() ? 'app_admin_association_board' : 'app_admin_association_assemblies'),
            icon: 'arrow-left',
        );

        return new AdminTop(info: $info, actions: $actions);
    }

    private function date(mixed $value): ?DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $value);

        return $date === false ? null : $date;
    }

    private function requireToken(Request $request, string $id): void
    {
        if (!$this->isCsrfTokenValid($id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }

    private function redirectToShow(Assembly $assembly): Response
    {
        return $this->redirectToRoute('app_admin_association_assemblies_show', ['id' => $assembly->getId()]);
    }

    private function requireOrganization(): Organization
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            throw $this->createNotFoundException('No association in this scope.');
        }

        return $organization;
    }

    private function requireAssembly(Organization $organization, int $id): Assembly
    {
        $assembly = $this->assemblies->find($organization, $id);
        if ($assembly === null) {
            throw $this->createNotFoundException('Assembly not found in the current association.');
        }

        return $assembly;
    }

    private function actor(): ?User
    {
        $user = $this->getUser();

        return $user instanceof User ? $user : null;
    }

    private function requireActor(): User
    {
        $user = $this->actor();
        if ($user === null) {
            throw $this->createAccessDeniedException('Login required.');
        }

        return $user;
    }
}
