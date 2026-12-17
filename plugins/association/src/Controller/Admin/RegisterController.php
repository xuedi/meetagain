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
use Plugin\Association\Entity\Charge;
use Plugin\Association\Entity\ChargeState;
use Plugin\Association\Entity\Mandate;
use Plugin\Association\Entity\MandateState;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\Receipt;
use Plugin\Association\Entity\RegisterExport;
use Plugin\Association\Entity\Term;
use Plugin\Association\Entity\TermState;
use Plugin\Association\Form\MemberType;
use Plugin\Association\Privacy\Consent;
use Plugin\Association\Privacy\ExportPurpose;
use Plugin\Association\Security\FinanceCipher;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Service\ChargeService;
use Plugin\Association\Service\ClaimService;
use Plugin\Association\Service\DonationService;
use Plugin\Association\Service\ExportService;
use Plugin\Association\Service\InvitationService;
use Plugin\Association\Service\MandateService;
use Plugin\Association\Service\MembershipTypeService;
use Plugin\Association\Service\OfficeService;
use Plugin\Association\Service\OrganizationService;
use Plugin\Association\Service\ReceiptService;
use Plugin\Association\Service\RegisterService;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/association/register')]
#[IsGranted(RegisterChecker::READ_ATTRIBUTE)]
final class RegisterController extends AbstractTabController implements AdminNavigationInterface, AdminTabsInterface
{
    public const string VIEW_FORMER = 'former';

    public function __construct(
        TranslatorInterface $translator,
        private readonly OrganizationService $organizations,
        private readonly RegisterService $register,
        private readonly MembershipTypeService $types,
        private readonly OfficeService $offices,
        private readonly ClaimService $claims,
        private readonly InvitationService $invitations,
        private readonly ExportService $exports,
        private readonly FinanceCipher $cipher,
        private readonly ChargeService $ledger,
        private readonly MandateService $mandates,
        private readonly DonationService $donations,
        private readonly ReceiptService $receipts,
    ) {
        parent::__construct($translator, 'register');
    }

    #[Route('', name: 'app_admin_association_register')]
    public function list(Request $request): Response
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return $this->redirectToRoute('app_admin_association_organization');
        }

        $current = $this->register->current($organization);
        $former = $this->register->former($organization);
        $showFormer = $request->query->get('view') === self::VIEW_FORMER;
        $top = $this->listTop(count($current), count($former), $showFormer, $this->claims->countOpen($organization));

        return $this->render('@Association/admin/register/list.html.twig', [
            'active' => $this->active(),
            'members' => $showFormer ? $former : $current,
            'showFormer' => $showFormer,
            'consents' => Consent::cases(),
            'today' => $this->register->today(),
            'adminTabs' => $this->getTabs(),
            'adminTop' => $top,
        ]);
    }

    #[Route('/new', name: 'app_admin_association_register_new', methods: ['GET', 'POST'])]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function new(Request $request): Response
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return $this->redirectToRoute('app_admin_association_organization');
        }

        return $this->form($request, $this->register->draft($organization));
    }

    #[Route('/export', name: 'app_admin_association_register_export', methods: ['GET', 'POST'])]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function export(Request $request): Response
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return $this->redirectToRoute('app_admin_association_organization');
        }

        $form = $this->exportForm($organization);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{purpose: ExportPurpose, requester: ?Member, reason: ?string, fields: list<string>} $data */
            $data = $form->getData();
            if ($data['purpose'] === ExportPurpose::ListRequest && $data['requester'] === null) {
                $form->get('requester')->addError(new FormError($this->translator->trans('association_admin_register.export_requester_required')));
            } else {
                $actor = $this->getUser();
                $csv = $this->exports->exportList(
                    $organization,
                    $data['purpose'],
                    $data['requester'],
                    $data['reason'],
                    $data['fields'],
                    $actor instanceof User ? $actor : null,
                );

                return new Response($csv, Response::HTTP_OK, [
                    'Content-Type' => 'text/csv; charset=UTF-8',
                    'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, sprintf(
                        'register-%s.csv',
                        $this->register->today()->format('Y-m-d'),
                    )),
                ]);
            }
        }

        $currentCount = count($this->register->current($organization));
        $summary = htmlspecialchars($this->translator->trans('association_admin_register.summary_current'));
        $info = [new AdminTopInfoHtml(sprintf('<strong>%d</strong>&nbsp;%s', $currentCount, $summary))];
        $actions = [new AdminTopActionButton(
            label: $this->translator->trans('global.button_back'),
            target: $this->generateUrl('app_admin_association_register'),
            icon: 'arrow-left',
        )];
        $response = new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);

        return $this->render(
            '@Association/admin/register/export.html.twig',
            [
                'active' => $this->active(),
                'form' => $form,
                'adminTabs' => $this->getTabs(),
                'adminTop' => new AdminTop(info: $info, actions: $actions),
            ],
            $response,
        );
    }

    #[Route('/{id}/edit', name: 'app_admin_association_register_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, int $id): Response
    {
        $organization = $this->organizations->current();
        $member = $organization === null ? null : $this->register->find($organization, $id);
        if ($member === null) {
            throw $this->createNotFoundException('Member not found in the current association.');
        }

        return $this->form($request, $member);
    }

    private function form(Request $request, Member $member): Response
    {
        $consentsBefore = $this->register->consentStates($member);
        $readsFinance = $this->isGranted(RegisterChecker::FINANCE_READ_ATTRIBUTE);
        $mayBeHeld = $member->isFormer($this->register->today()) && !$member->isPseudonymised();
        $birthDateBefore = $this->cipher->birthDateOf($member);
        $form = $this->createForm(MemberType::class, $member, [
            'types' => $this->types->choosable($member->getOrganization(), $member->getMembershipType()),
            'payers' => $this->register->payerChoices($member),
            'birth_date' => $readsFinance ? $birthDateBefore : null,
            'edit_birth_date' => $this->isGranted(RegisterChecker::FINANCE_ATTRIBUTE),
            'disabled' => !$this->mayManage($request) || $member->isPseudonymised(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && !$member->isPseudonymised()) {
            $violations = $this->register->violations($member);
            foreach ($violations as $violation) {
                $form->addError(new FormError($violation->trans($this->translator)));
            }
            if ($violations === []) {
                $actor = $this->getUser();
                $actor = $actor instanceof User ? $actor : null;
                if ($this->isGranted(RegisterChecker::FINANCE_ATTRIBUTE)) {
                    $birthDate = $form->get('birthDate')->getData();
                    $this->cipher->setBirthDate($member, $birthDate instanceof DateTimeImmutable ? $birthDate : null);
                }
                $this->register->save($member, $actor);
                foreach ($this->register->consentStates($member) as $kind => $given) {
                    if ($given !== $consentsBefore[$kind]) {
                        $this->register->logChange($member, Consent::from($kind)->change($given), $actor);
                    }
                }

                return $this->redirectToRoute('app_admin_association_register_edit', ['id' => $member->getId()]);
            }
        }

        return $this->render('@Association/admin/register/edit.html.twig', [
            'active' => $this->active(),
            'form' => $form,
            'member' => $member,
            'payees' => $this->register->payees($member),
            'terms' => $this->termsWithStates($member),
            'invitation' => $member->getUser() === null ? $this->invitations->openFor($member) : null,
            'suggestions' => $this->isGranted(RegisterChecker::ATTRIBUTE) ? $this->register->accountSuggestions($member) : [],
            'retentionEnd' => $member->isFormer($this->register->today()) ? $this->register->retentionEndFor($member) : null,
            'requests' => $this->exports->requestsOf($member),
            'hasBirthDate' => $member->getEncryptedBirthDate() !== null,
            'hold' => $mayBeHeld ? $this->register->financeHold($member) : null,
            'finance' => $readsFinance ? $this->finance($member) : null,
            'today' => $this->register->today(),
            'adminTabs' => $this->getTabs(),
            'adminTop' => $this->top($member),
        ]);
    }

    /**
     * @return array{charges: list<array{charge: Charge, open: int, state: ChargeState}>, open: int, mandate: ?Mandate, mandateState: ?MandateState, iban: ?string, donations: int, receipts: list<Receipt>}
     */
    private function finance(Member $member): array
    {
        $payer = $member->getPayer() ?? $member;
        $charges = $this->ledger->ofMember($member);
        $open = 0;
        foreach ($charges as $row) {
            $open += $row['state']->isOutstanding() ? $row['open'] : 0;
        }
        $mandate = $this->mandates->latestOf($payer);

        return [
            'charges' => $charges,
            'open' => $open,
            'mandate' => $mandate,
            'mandateState' => $mandate === null ? null : $this->mandates->stateOf($mandate),
            'iban' => $mandate === null ? null : $this->mandates->maskedIban($mandate),
            'donations' => count($this->donations->ofMember($member)),
            'receipts' => $this->receipts->ofMember($member),
        ];
    }

    /**
     * @return list<array{term: Term, state: TermState}>
     */
    private function termsWithStates(Member $member): array
    {
        $terms = [];
        foreach ($this->offices->termsOf($member) as $term) {
            $terms[] = ['term' => $term, 'state' => $this->offices->state($term)];
        }

        return $terms;
    }

    private function listTop(int $currentCount, int $formerCount, bool $showFormer, int $openClaims): AdminTop
    {
        $summary = htmlspecialchars($this->translator->trans('association_admin_register.summary_current'));
        $info = [new AdminTopInfoHtml(sprintf('<strong>%d</strong>&nbsp;%s', $currentCount, $summary))];

        $actions = [];
        if ($this->isGranted(RegisterChecker::ATTRIBUTE)) {
            $actions[] = new AdminTopActionButton(
                label: $this->translator->trans('association_admin_register.button_new'),
                target: $this->generateUrl('app_admin_association_register_new'),
                icon: 'plus',
            );
            $actions[] = new AdminTopActionButton(
                label: $this->translator->trans('association_admin_register.button_export'),
                target: $this->generateUrl('app_admin_association_register_export'),
                icon: 'file-export',
            );
            $actions[] = new AdminTopActionButton(
                label: $this->translator->trans('association_admin_register.button_import'),
                target: $this->generateUrl('app_admin_association_import'),
                icon: 'file-import',
            );
        }
        $actions[] = new AdminTopActionButton(
            label: $this->translator->trans('association_admin_register.button_claims', ['%count%' => $openClaims]),
            target: $this->generateUrl('app_admin_association_claims'),
            icon: 'id-card',
            variant: $openClaims > 0 ? 'is-warning' : null,
        );
        $viewLabel = $this->translator->trans($showFormer ? 'association_admin_register.view_former' : 'association_admin_register.view_current');
        $actions[] = new AdminTopActionDropdown(
            label: $this->translator->trans('association_admin_register.view_filter_label', ['%view%' => $viewLabel]),
            options: [
                new AdminTopActionDropdownOption(
                    label: $this->translator->trans('association_admin_register.view_current'),
                    target: $this->generateUrl('app_admin_association_register'),
                    isActive: !$showFormer,
                    count: $currentCount,
                ),
                new AdminTopActionDropdownOption(
                    label: $this->translator->trans('association_admin_register.view_former'),
                    target: $this->generateUrl('app_admin_association_register', ['view' => self::VIEW_FORMER]),
                    isActive: $showFormer,
                    count: $formerCount,
                ),
            ],
            icon: 'filter',
        );

        return new AdminTop(info: $info, actions: $actions);
    }

    private function top(Member $member): AdminTop
    {
        $back = new AdminTopActionButton(
            label: $this->translator->trans('global.button_back'),
            target: $this->generateUrl('app_admin_association_register', $member->isFormer($this->register->today()) ? ['view' => self::VIEW_FORMER] : []),
            icon: 'arrow-left',
        );
        $id = $member->getId();
        if ($id === null) {
            $title = htmlspecialchars($this->translator->trans('association_admin_register.page_title_new'));

            return new AdminTop(info: [new AdminTopInfoHtml(sprintf('<strong>%s</strong>', $title))], actions: [$back]);
        }

        $name = htmlspecialchars($this->nameOf($member));
        $info = [
            new AdminTopInfoHtml(sprintf('<strong>%s</strong>', $name)),
            new AdminTopInfoHtml($this->stateTag($member)),
        ];
        if (!$this->isGranted(RegisterChecker::ATTRIBUTE) || $member->isPseudonymised()) {
            return new AdminTop(info: $info, actions: [$back]);
        }

        $actions = [];
        if ($this->register->mayRecordNotice($member)) {
            $actions[] = new AdminTopActionButton(
                label: $this->translator->trans('association_admin_register.button_notice'),
                target: $this->generateUrl('app_admin_association_register_notice', ['id' => $id]),
                icon: 'envelope-open-text',
            );
        }
        if ($this->register->mayWithdrawNotice($member)) {
            $actions[] = new AdminTopActionForm(
                label: $this->translator->trans('association_admin_register.button_withdraw'),
                target: $this->generateUrl('app_admin_association_register_withdraw', ['id' => $id]),
                csrfTokenId: 'association_register_withdraw' . $id,
                icon: 'rotate-left',
                variant: 'is-warning',
            );
        }
        if ($this->register->mayRecordExit($member)) {
            $actions[] = new AdminTopActionButton(
                label: $this->translator->trans('association_admin_register.button_exit'),
                target: $this->generateUrl('app_admin_association_register_exit', ['id' => $id]),
                icon: 'door-open',
            );
        }
        $actions[] = $member->getUser() === null
            ? new AdminTopActionButton(
                label: $this->translator->trans('association_admin_register.button_link'),
                target: $this->generateUrl('app_admin_association_register_account', ['id' => $id]),
                icon: 'link',
            )
            : new AdminTopActionForm(
                label: $this->translator->trans('association_admin_register.button_unlink'),
                target: $this->generateUrl('app_admin_association_register_unlink', ['id' => $id]),
                csrfTokenId: 'association_register_unlink' . $id,
                icon: 'link-slash',
                variant: 'is-warning',
            );
        $actions[] = new AdminTopActionForm(
            label: $this->translator->trans('association_admin_register.button_copy'),
            target: $this->generateUrl('app_admin_association_register_copy', ['id' => $id]),
            csrfTokenId: 'association_register_copy' . $id,
            icon: 'file-lines',
        );
        if ($this->register->mayPseudonymise($member)) {
            $actions[] = new AdminTopActionForm(
                label: $this->translator->trans('association_admin_register.button_erase'),
                target: $this->generateUrl('app_admin_association_register_erase', ['id' => $id]),
                csrfTokenId: 'association_register_erase' . $id,
                icon: 'user-slash',
                variant: 'is-danger',
                confirm: $this->translator->trans('association_admin_register.confirm_erase'),
            );
        }
        if ($this->invitations->mayInvite($member)) {
            $actions[] = new AdminTopActionForm(
                label: $this->translator->trans(
                    $this->invitations->openFor($member) === null
                        ? 'association_admin_register.button_invite'
                        : 'association_admin_register.button_invite_again',
                ),
                target: $this->generateUrl('app_admin_association_register_invite', ['id' => $id]),
                csrfTokenId: 'association_register_invite' . $id,
                icon: 'paper-plane',
            );
        }
        $actions[] = $back;

        return new AdminTop(info: $info, actions: $actions);
    }

    private function stateTag(Member $member): string
    {
        $today = $this->register->today();
        $exitOn = $member->getExitOn()?->format('Y-m-d') ?? '';
        [$variant, $label] = match (true) {
            $member->isPseudonymised() => [
                'is-light',
                $this->translator->trans('association_admin_register.state_pseudonymised', [
                    '%date%' => $member->getPseudonymisedOn()?->format('Y-m-d') ?? '',
                ]),
            ],
            $member->isFormer($today) => ['is-light', $this->translator->trans('association_admin_register.state_former', ['%date%' => $exitOn])],
            $member->isLeaving($today) => ['is-warning', $this->translator->trans('association_admin_register.state_leaving', ['%date%' => $exitOn])],
            default => ['is-success', $this->translator->trans('association_admin_register.state_active')],
        };

        return sprintf('<span class="tag %s is-medium">%s</span>', $variant, htmlspecialchars($label));
    }

    private function nameOf(Member $member): string
    {
        if ($member->isPseudonymised()) {
            return $this->translator->trans('association_admin_register.former_member', ['%number%' => $member->getMemberNumber()]);
        }

        return sprintf('%d %s', $member->getMemberNumber(), $member->getDisplayName());
    }

    private function exportForm(Organization $organization): FormInterface
    {
        $fieldLabels = array_map(static fn(string $field): string => 'association_admin_register.export_field_' . $field, RegisterExport::OPTIONAL_FIELDS);

        return $this
            ->createFormBuilder(['purpose' => ExportPurpose::BoardUse, 'requester' => null, 'reason' => null, 'fields' => []])
            ->add('purpose', EnumType::class, [
                'label' => 'association_admin_register.field_export_purpose',
                'class' => ExportPurpose::class,
                'choices' => ExportPurpose::forList(),
                'choice_label' => static fn(ExportPurpose $purpose): string => $purpose->label(),
                'expanded' => true,
                'constraints' => [new NotNull()],
            ])
            ->add('requester', EntityType::class, [
                'label' => 'association_admin_register.field_export_requester',
                'help' => 'association_admin_register.help_export_requester',
                'class' => Member::class,
                'choice_translation_domain' => false,
                'choices' => $this->register->current($organization),
                'choice_label' => static fn(Member $member): string => sprintf('%d - %s', $member->getMemberNumber(), $member->getDisplayName()),
                'required' => false,
                'placeholder' => 'association_admin_register.field_export_requester_none',
            ])
            ->add('reason', TextareaType::class, [
                'label' => 'association_admin_register.field_export_reason',
                'help' => 'association_admin_register.help_export_reason',
                'required' => false,
                'attr' => ['rows' => 2],
                'constraints' => [new Length(max: ExportService::REASON_MAX_LENGTH)],
            ])
            ->add('fields', ChoiceType::class, [
                'label' => 'association_admin_register.field_export_fields',
                'help' => 'association_admin_register.help_export_fields',
                'choices' => array_combine($fieldLabels, RegisterExport::OPTIONAL_FIELDS),
                'multiple' => true,
                'expanded' => true,
                'required' => false,
            ])
            ->getForm();
    }
}
