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
use Plugin\Association\Activity\Messages\RegisterChanged;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Term;
use Plugin\Association\Entity\TermState;
use Plugin\Association\Form\MemberType;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Service\ClaimService;
use Plugin\Association\Service\InvitationService;
use Plugin\Association\Service\MembershipTypeService;
use Plugin\Association\Service\OfficeService;
use Plugin\Association\Service\OrganizationService;
use Plugin\Association\Service\RegisterService;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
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
            'active' => self::ACTIVE,
            'members' => $showFormer ? $former : $current,
            'showFormer' => $showFormer,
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
        $wasListed = $member->isListed();
        $form = $this->createForm(MemberType::class, $member, [
            'types' => $this->types->choosable($member->getOrganization(), $member->getMembershipType()),
            'payers' => $this->register->payerChoices($member),
            'disabled' => !$this->mayManage($request),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $violations = $this->register->violations($member);
            foreach ($violations as $violation) {
                $form->addError(new FormError($violation->trans($this->translator)));
            }
            if ($violations === []) {
                $actor = $this->getUser();
                $actor = $actor instanceof User ? $actor : null;
                $this->register->save($member, $actor);
                if ($member->isListed() !== $wasListed) {
                    $this->register->logChange(
                        $member,
                        $member->isListed() ? RegisterChanged::LISTING_CONSENT_GIVEN : RegisterChanged::LISTING_CONSENT_WITHDRAWN,
                        $actor,
                    );
                }

                return $this->redirectToRoute('app_admin_association_register_edit', ['id' => $member->getId()]);
            }
        }

        return $this->render('@Association/admin/register/edit.html.twig', [
            'active' => self::ACTIVE,
            'form' => $form,
            'member' => $member,
            'payees' => $this->register->payees($member),
            'terms' => $this->termsWithStates($member),
            'invitation' => $member->getUser() === null ? $this->invitations->openFor($member) : null,
            'suggestions' => $this->isGranted(RegisterChecker::ATTRIBUTE) ? $this->register->accountSuggestions($member) : [],
            'today' => $this->register->today(),
            'adminTabs' => $this->getTabs(),
            'adminTop' => $this->top($member),
        ]);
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
        $info = [new AdminTopInfoHtml(sprintf(
            '<strong>%d</strong>&nbsp;%s',
            $currentCount,
            htmlspecialchars($this->translator->trans('association_admin_register.summary_current')),
        ))];

        $actions = [];
        if ($this->isGranted(RegisterChecker::ATTRIBUTE)) {
            $actions[] = new AdminTopActionButton(
                label: $this->translator->trans('association_admin_register.button_new'),
                target: $this->generateUrl('app_admin_association_register_new'),
                icon: 'plus',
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
            return new AdminTop(info: [new AdminTopInfoHtml(sprintf(
                '<strong>%s</strong>',
                htmlspecialchars($this->translator->trans('association_admin_register.page_title_new')),
            ))], actions: [$back]);
        }

        $info = [
            new AdminTopInfoHtml(sprintf('<strong>%d&nbsp;%s</strong>', $member->getMemberNumber(), htmlspecialchars($member->getDisplayName()))),
            new AdminTopInfoHtml($this->stateTag($member)),
        ];
        if (!$this->isGranted(RegisterChecker::ATTRIBUTE)) {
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
            $member->isFormer($today) => ['is-light', $this->translator->trans('association_admin_register.state_former', ['%date%' => $exitOn])],
            $member->isLeaving($today) => ['is-warning', $this->translator->trans('association_admin_register.state_leaving', ['%date%' => $exitOn])],
            default => ['is-success', $this->translator->trans('association_admin_register.state_active')],
        };

        return sprintf('<span class="tag %s is-medium">%s</span>', $variant, htmlspecialchars($label));
    }
}
