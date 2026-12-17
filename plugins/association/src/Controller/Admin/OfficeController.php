<?php declare(strict_types=1);

namespace Plugin\Association\Controller\Admin;

use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\Actions\AdminTopActionButton;
use App\Admin\Top\AdminTop;
use App\Admin\Top\Infos\AdminTopInfoHtml;
use App\Entity\User;
use DateTimeImmutable;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Office;
use Plugin\Association\Entity\OfficeAccess;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\Term;
use Plugin\Association\Entity\TermEndReason;
use Plugin\Association\Entity\TermState;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Service\OfficeService;
use Plugin\Association\Service\OrganizationService;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Constraints\Positive;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/association/offices')]
#[IsGranted(RegisterChecker::READ_ATTRIBUTE)]
final class OfficeController extends AbstractTabController implements AdminNavigationInterface, AdminTabsInterface
{
    public function __construct(
        TranslatorInterface $translator,
        private readonly OrganizationService $organizations,
        private readonly OfficeService $offices,
    ) {
        parent::__construct($translator, 'offices');
    }

    #[Route('', name: 'app_admin_association_offices')]
    public function list(): Response
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return $this->redirectToRoute('app_admin_association_organization');
        }

        $offices = $this->offices->all($organization);
        $holders = $this->offices->holdersByOffice($organization);
        $heldOver = $this->heldOverIds($holders);
        $counts = $this->offices->termCounts($organization);
        $representation = $this->offices->representation($organization);
        $warnings = $this->offices->warnings($organization);
        $top = $this->listTop(count($offices), count($warnings));

        return $this->render('@Association/admin/offices/list.html.twig', [
            'active' => $this->active(),
            'offices' => $offices,
            'holders' => $holders,
            'heldOver' => $heldOver,
            'counts' => $counts,
            'representation' => $representation,
            'warnings' => $warnings,
            'adminTabs' => $this->getTabs(),
            'adminTop' => $top,
        ]);
    }

    #[Route('/new', name: 'app_admin_association_offices_new', methods: ['GET', 'POST'])]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function new(Request $request): Response
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return $this->redirectToRoute('app_admin_association_organization');
        }

        return $this->form($request, $this->offices->draft($organization));
    }

    #[Route('/{id}/edit', name: 'app_admin_association_offices_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, int $id): Response
    {
        return $this->form($request, $this->requireOffice($id));
    }

    #[Route('/{id}/delete', name: 'app_admin_association_offices_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function delete(Request $request, int $id): Response
    {
        $office = $this->requireOffice($id);
        $this->requireToken($request, 'association_offices_delete' . $id);
        if (!$this->offices->deleteOffice($office, $this->actor())) {
            $this->addFlash('error', $this->translator->trans('association_admin_offices.flash_in_use'));
        }

        return $this->redirectToRoute('app_admin_association_offices');
    }

    #[Route('/{id}/appoint', name: 'app_admin_association_offices_appoint', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function appoint(Request $request, int $id): Response
    {
        $office = $this->requireOffice($id);
        $today = $this->offices->today();
        $form = $this
            ->createFormBuilder([
                'member' => null,
                'startsOn' => $today,
                'plannedEndOn' => $this->offices->plannedEndFor($office, $today),
                'succeeds' => $this->offices->preselectedSuccession($office),
            ])
            ->add('member', EntityType::class, [
                'label' => 'association_admin_offices.field_member',
                'help' => 'association_admin_offices.help_member',
                'class' => Member::class,
                'choice_translation_domain' => false,
                'choices' => $this->offices->holderChoices($office->getOrganization()),
                'choice_label' => static fn(Member $member): string => sprintf('%d - %s', $member->getMemberNumber(), $member->getDisplayName()),
                'placeholder' => '',
                'constraints' => [new NotNull()],
            ])
            ->add('startsOn', DateType::class, [
                'label' => 'association_admin_offices.field_starts_on',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'html5' => false,
                'format' => 'yyyy-MM-dd',
                'constraints' => [new NotNull()],
            ])
            ->add('plannedEndOn', DateType::class, [
                'label' => 'association_admin_offices.field_planned_end_on',
                'help' => 'association_admin_offices.help_planned_end_on',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'html5' => false,
                'format' => 'yyyy-MM-dd',
                'required' => false,
            ])
            ->add('succeeds', EntityType::class, [
                'label' => 'association_admin_offices.field_succeeds',
                'help' => 'association_admin_offices.help_succeeds',
                'class' => Term::class,
                'choice_translation_domain' => false,
                'choices' => $this->offices->successionChoices($office),
                'choice_label' => static fn(Term $term): string => sprintf(
                    '%d - %s (%s)',
                    $term->getMember()->getMemberNumber(),
                    $term->getMember()->getDisplayName(),
                    $term->getStartsOn()->format('Y-m-d'),
                ),
                'required' => false,
                'placeholder' => 'association_admin_offices.field_succeeds_none',
            ])
            ->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $term = $this->appointed($form, $office);
            $succeeds = $form->get('succeeds')->getData();
            $succeeds = $succeeds instanceof Term ? $succeeds : null;
            $violations = $term === null ? [] : $this->offices->appointViolations($term, $succeeds);
            $this->addErrors($form, $violations);
            if ($term !== null && $violations === []) {
                $this->offices->appoint($term, $succeeds, $this->actor());

                return $this->toOffice($office);
            }
        }

        return $this->render('@Association/admin/offices/appoint.html.twig', [
            'active' => $this->active(),
            'form' => $form,
            'adminTabs' => $this->getTabs(),
            'adminTop' => $this->top($office, true),
        ]);
    }

    #[Route('/terms/{id}/end', name: 'app_admin_association_offices_term_end', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function end(Request $request, int $id): Response
    {
        $term = $this->requireTerm($id);
        if (!$this->offices->mayEnd($term)) {
            return $this->toOffice($term->getOffice());
        }

        $form = $this
            ->createFormBuilder(['endedOn' => $this->offices->today()])
            ->add('endedOn', DateType::class, [
                'label' => 'association_admin_offices.field_ended_on',
                'help' => 'association_admin_offices.help_ended_on',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'html5' => false,
                'format' => 'yyyy-MM-dd',
                'constraints' => [new NotNull()],
            ])
            ->add('reason', EnumType::class, [
                'label' => 'association_admin_offices.field_end_reason',
                'class' => TermEndReason::class,
                'choices' => TermEndReason::recordable(),
                'choice_label' => static fn(TermEndReason $reason): string => $reason->label(),
                'constraints' => [new NotNull()],
            ])
            ->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $endedOn = $form->get('endedOn')->getData();
            $reason = $form->get('reason')->getData();
            if ($endedOn instanceof DateTimeImmutable && $reason instanceof TermEndReason) {
                $violations = $this->offices->endViolations($term, $endedOn);
                $this->addErrors($form, $violations);
                if ($violations === []) {
                    $this->offices->endTerm($term, $endedOn, $reason, $this->actor());

                    return $this->toOffice($term->getOffice());
                }
            }
        }

        return $this->render('@Association/admin/offices/end.html.twig', [
            'active' => $this->active(),
            'form' => $form,
            'term' => $term,
            'adminTabs' => $this->getTabs(),
            'adminTop' => $this->top($term->getOffice(), true),
        ]);
    }

    #[Route('/terms/{id}/delete', name: 'app_admin_association_offices_term_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function deleteTerm(Request $request, int $id): Response
    {
        $term = $this->requireTerm($id);
        $this->requireToken($request, 'association_offices_term_delete' . $id);
        $office = $term->getOffice();
        $this->offices->deleteTerm($term, $this->actor());

        return $this->toOffice($office);
    }

    private function form(Request $request, Office $office): Response
    {
        $form = $this->buildForm($office, $this->mayManage($request));
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $violations = $this->offices->officeViolations($office);
            $this->addErrors($form, $violations);
            if ($violations === []) {
                $this->offices->saveOffice($office, $this->actor());

                return $this->toOffice($office);
            }
        }

        $terms = $office->getId() === null ? [] : $this->offices->terms($office);
        $states = [];
        $mayEnd = [];
        foreach ($terms as $term) {
            $states[(int) $term->getId()] = $this->offices->state($term);
            $mayEnd[(int) $term->getId()] = $this->offices->mayEnd($term);
        }

        return $this->render('@Association/admin/offices/edit.html.twig', [
            'active' => $this->active(),
            'form' => $form,
            'office' => $office,
            'terms' => $terms,
            'states' => $states,
            'mayEnd' => $mayEnd,
            'adminTabs' => $this->getTabs(),
            'adminTop' => $this->top($office),
        ]);
    }

    private function buildForm(Office $office, bool $mayManage): FormInterface
    {
        return $this
            ->createFormBuilder($office, ['data_class' => Office::class, 'disabled' => !$mayManage])
            ->add('name', TextType::class, [
                'label' => 'association_admin_offices.field_name',
                'constraints' => [new NotBlank(), new Length(max: 191)],
            ])
            ->add('board', CheckboxType::class, [
                'label' => 'association_admin_offices.field_board',
                'help' => 'association_admin_offices.help_board',
                'required' => false,
            ])
            ->add('access', EnumType::class, [
                'label' => 'association_admin_offices.field_access',
                'help' => 'association_admin_offices.help_access',
                'class' => OfficeAccess::class,
                'choice_label' => static fn(OfficeAccess $access): string => $access->label(),
            ])
            ->add('financeAccess', EnumType::class, [
                'label' => 'association_admin_offices.field_finance_access',
                'help' => 'association_admin_offices.help_finance_access',
                'class' => OfficeAccess::class,
                'choice_label' => static fn(OfficeAccess $access): string => $access->label(),
            ])
            ->add('audits', CheckboxType::class, [
                'label' => 'association_admin_offices.field_audits',
                'help' => 'association_admin_offices.help_audits',
                'required' => false,
            ])
            ->add('seats', IntegerType::class, [
                'label' => 'association_admin_offices.field_seats',
                'attr' => ['min' => 1],
                'constraints' => [new NotNull(), new Positive()],
            ])
            ->add('termYears', IntegerType::class, [
                'label' => 'association_admin_offices.field_term_years',
                'help' => 'association_admin_offices.help_term_years',
                'required' => false,
                'attr' => ['min' => 1],
                'constraints' => [new Positive()],
            ])
            ->add('position', IntegerType::class, [
                'label' => 'association_admin_offices.field_position',
                'constraints' => [new NotNull()],
            ])
            ->add('archived', CheckboxType::class, [
                'label' => 'association_admin_offices.field_archived',
                'help' => 'association_admin_offices.help_archived',
                'required' => false,
            ])
            ->getForm();
    }

    private function appointed(FormInterface $form, Office $office): ?Term
    {
        $member = $form->get('member')->getData();
        $startsOn = $form->get('startsOn')->getData();
        if (!$member instanceof Member || !$startsOn instanceof DateTimeImmutable) {
            return null;
        }

        $term = $this->offices->draftTerm($office, $member, $startsOn);
        $plannedEndOn = $form->get('plannedEndOn')->getData();
        $term->setPlannedEndOn($plannedEndOn instanceof DateTimeImmutable ? $plannedEndOn : null);

        return $term;
    }

    /**
     * @param list<TranslatableMessage> $violations
     */
    private function addErrors(FormInterface $form, array $violations): void
    {
        foreach ($violations as $violation) {
            $form->addError(new FormError($violation->trans($this->translator)));
        }
    }

    /**
     * @param array<int, list<Term>> $holders
     * @return list<int>
     */
    private function heldOverIds(array $holders): array
    {
        $heldOver = [];
        foreach ($holders as $terms) {
            foreach ($terms as $term) {
                if ($this->offices->state($term) === TermState::HeldOver) {
                    $heldOver[] = (int) $term->getId();
                }
            }
        }

        return $heldOver;
    }

    private function listTop(int $officeCount, int $warningCount): AdminTop
    {
        $summary = htmlspecialchars($this->translator->trans('association_admin_offices.summary_total'));
        $info = [new AdminTopInfoHtml(sprintf('<strong>%d</strong>&nbsp;%s', $officeCount, $summary))];
        if ($warningCount > 0) {
            $info[] = new AdminTopInfoHtml(sprintf(
                '<span class="tag is-warning is-medium">%s</span>',
                htmlspecialchars($this->translator->trans('association_admin_offices.tag_warnings', ['%count%' => $warningCount])),
            ));
        }

        $actions = [];
        if ($this->isGranted(RegisterChecker::ATTRIBUTE)) {
            $actions[] = new AdminTopActionButton(
                label: $this->translator->trans('association_admin_offices.button_new'),
                target: $this->generateUrl('app_admin_association_offices_new'),
                icon: 'plus',
            );
        }

        return new AdminTop(info: $info, actions: $actions);
    }

    private function top(Office $office, bool $backToOffice = false): AdminTop
    {
        $back = new AdminTopActionButton(
            label: $this->translator->trans('global.button_back'),
            target: $backToOffice
                ? $this->generateUrl('app_admin_association_offices_edit', ['id' => $office->getId()])
                : $this->generateUrl('app_admin_association_offices'),
            icon: 'arrow-left',
        );
        if ($office->getId() === null) {
            $title = htmlspecialchars($this->translator->trans('association_admin_offices.page_title_new'));

            return new AdminTop(info: [new AdminTopInfoHtml(sprintf('<strong>%s</strong>', $title))], actions: [$back]);
        }

        $actions = [];
        if (!$backToOffice && !$office->isArchived() && $this->isGranted(RegisterChecker::ATTRIBUTE)) {
            $actions[] = new AdminTopActionButton(
                label: $this->translator->trans('association_admin_offices.button_appoint'),
                target: $this->generateUrl('app_admin_association_offices_appoint', ['id' => $office->getId()]),
                icon: 'user-plus',
            );
        }
        $actions[] = $back;

        $name = htmlspecialchars($office->getName());
        $info = [new AdminTopInfoHtml(sprintf('<strong>%s</strong>', $name))];
        if ($office->isBoard()) {
            $info[] = new AdminTopInfoHtml(sprintf(
                '<span class="tag is-light is-medium">%s</span>',
                htmlspecialchars($this->translator->trans('association_admin_offices.tag_board')),
            ));
        }

        return new AdminTop(info: $info, actions: $actions);
    }

    private function requireOffice(int $id): Office
    {
        $organization = $this->organizations->current();
        $office = $organization instanceof Organization ? $this->offices->find($organization, $id) : null;
        if ($office === null) {
            throw $this->createNotFoundException('Office not found in the current association.');
        }

        return $office;
    }

    private function requireTerm(int $id): Term
    {
        $organization = $this->organizations->current();
        $term = $organization instanceof Organization ? $this->offices->findTerm($organization, $id) : null;
        if ($term === null) {
            throw $this->createNotFoundException('Term not found in the current association.');
        }

        return $term;
    }

    private function requireToken(Request $request, string $tokenId): void
    {
        if (!$this->isCsrfTokenValid($tokenId, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }

    private function toOffice(Office $office): Response
    {
        return $this->redirectToRoute('app_admin_association_offices_edit', ['id' => $office->getId()]);
    }

    private function actor(): ?User
    {
        $user = $this->getUser();

        return $user instanceof User ? $user : null;
    }
}
