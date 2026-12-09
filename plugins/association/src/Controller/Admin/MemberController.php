<?php declare(strict_types=1);

namespace Plugin\Association\Controller\Admin;

use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\Actions\AdminTopActionButton;
use App\Admin\Top\AdminTop;
use App\Admin\Top\Infos\AdminTopInfoHtml;
use App\Entity\User;
use DateTimeImmutable;
use Plugin\Association\Entity\ExitReason;
use Plugin\Association\Entity\Member;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Service\ExportService;
use Plugin\Association\Service\InvitationService;
use Plugin\Association\Service\OfficeService;
use Plugin\Association\Service\OrganizationService;
use Plugin\Association\Service\PrivacyService;
use Plugin\Association\Service\RegisterService;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\SubmitButton;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/association/register/{id}', requirements: ['id' => '\d+'])]
#[IsGranted(RegisterChecker::ATTRIBUTE)]
final class MemberController extends AbstractTabController implements AdminNavigationInterface, AdminTabsInterface
{
    public function __construct(
        TranslatorInterface $translator,
        private readonly OrganizationService $organizations,
        private readonly RegisterService $register,
        private readonly InvitationService $invitations,
        private readonly ExportService $exports,
        private readonly PrivacyService $privacy,
        private readonly OfficeService $offices,
    ) {
        parent::__construct($translator, 'register');
    }

    #[Route('/notice', name: 'app_admin_association_register_notice', methods: ['GET', 'POST'])]
    public function notice(Request $request, int $id): Response
    {
        $member = $this->requireMember($id);
        if (!$this->register->mayRecordNotice($member)) {
            return $this->toMember($member);
        }

        $form = $this
            ->createFormBuilder(['receivedOn' => $this->register->today()])
            ->add('receivedOn', DateType::class, [
                'label' => 'association_admin_register.field_notice_received_on',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'html5' => false,
                'format' => 'yyyy-MM-dd',
                'constraints' => [new NotNull()],
            ])
            ->add('preview', SubmitType::class, ['label' => 'association_admin_register.button_preview'])
            ->add('confirm', SubmitType::class, ['label' => 'association_admin_register.button_confirm_notice'])
            ->getForm();
        $form->handleRequest($request);

        $exitOn = null;
        if ($form->isSubmitted() && $form->isValid()) {
            $receivedOn = $form->get('receivedOn')->getData();
            if ($receivedOn instanceof DateTimeImmutable) {
                if ($this->clicked($form, 'confirm')) {
                    $this->register->recordNotice($member, $receivedOn, $this->actor());

                    return $this->toMember($member);
                }
                $exitOn = $this->register->exitDateFor($member, $receivedOn);
            }
        }

        return $this->render('@Association/admin/register/notice.html.twig', [
            'active' => $this->active(),
            'form' => $form,
            'exitOn' => $exitOn,
            'adminTabs' => $this->getTabs(),
            'adminTop' => $this->top($member),
        ]);
    }

    #[Route('/withdraw', name: 'app_admin_association_register_withdraw', methods: ['POST'])]
    public function withdraw(Request $request, int $id): Response
    {
        $member = $this->requireMember($id);
        $this->requireToken($request, 'association_register_withdraw' . $id);
        if ($this->register->mayWithdrawNotice($member)) {
            $this->register->withdrawNotice($member, $this->actor());
        }

        return $this->toMember($member);
    }

    #[Route('/exit', name: 'app_admin_association_register_exit', methods: ['GET', 'POST'])]
    public function exit(Request $request, int $id): Response
    {
        $member = $this->requireMember($id);
        if (!$this->register->mayRecordExit($member)) {
            return $this->toMember($member);
        }

        $form = $this
            ->createFormBuilder(['exitOn' => $this->register->today()])
            ->add('exitOn', DateType::class, [
                'label' => 'association_admin_register.field_exit_on',
                'help' => 'association_admin_register.help_exit_on',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'html5' => false,
                'format' => 'yyyy-MM-dd',
                'constraints' => [new NotNull()],
            ])
            ->add('reason', EnumType::class, [
                'label' => 'association_admin_register.field_exit_reason',
                'class' => ExitReason::class,
                'choices' => ExitReason::recordable(),
                'choice_label' => static fn(ExitReason $reason): string => $reason->label(),
                'constraints' => [new NotNull()],
            ])
            ->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $exitOn = $form->get('exitOn')->getData();
            $reason = $form->get('reason')->getData();
            if ($exitOn instanceof DateTimeImmutable && $reason instanceof ExitReason) {
                $this->register->recordExit($member, $exitOn, $reason, $this->actor());

                return $this->toMember($member);
            }
        }

        return $this->render('@Association/admin/register/exit.html.twig', [
            'active' => $this->active(),
            'form' => $form,
            'adminTabs' => $this->getTabs(),
            'adminTop' => $this->top($member),
        ]);
    }

    #[Route('/account', name: 'app_admin_association_register_account', methods: ['GET'])]
    public function account(Request $request, int $id): Response
    {
        $member = $this->requireMember($id);
        if ($member->getUser() !== null || $member->isPseudonymised()) {
            return $this->toMember($member);
        }

        $search = trim((string) $request->query->get('q', ''));

        return $this->render('@Association/admin/register/account.html.twig', [
            'active' => $this->active(),
            'member' => $member,
            'search' => $search,
            'candidates' => $this->register->linkCandidates($member->getOrganization(), $search),
            'adminTabs' => $this->getTabs(),
            'adminTop' => $this->top($member),
        ]);
    }

    #[Route('/account/{userId}', name: 'app_admin_association_register_link', requirements: ['userId' => '\d+'], methods: ['POST'])]
    public function link(Request $request, int $id, int $userId): Response
    {
        $member = $this->requireMember($id);
        $this->requireToken($request, 'association_register_link' . $id . '_' . $userId);
        if (!$this->register->link($member, $userId, $this->actor())) {
            throw $this->createNotFoundException('Account not available for this member.');
        }

        return $this->toMember($member);
    }

    #[Route('/unlink', name: 'app_admin_association_register_unlink', methods: ['POST'])]
    public function unlink(Request $request, int $id): Response
    {
        $member = $this->requireMember($id);
        $this->requireToken($request, 'association_register_unlink' . $id);
        $this->register->unlink($member, $this->actor());

        return $this->toMember($member);
    }

    #[Route('/invite', name: 'app_admin_association_register_invite', methods: ['POST'])]
    public function invite(Request $request, int $id): Response
    {
        $member = $this->requireMember($id);
        $this->requireToken($request, 'association_register_invite' . $id);
        if ($this->invitations->send($member, $this->actor(), $request->getLocale())) {
            $this->addFlash('success', $this->translator->trans('association_admin_register.flash_invited'));
        }

        return $this->toMember($member);
    }

    #[Route('/erase', name: 'app_admin_association_register_erase', methods: ['POST'])]
    public function erase(Request $request, int $id): Response
    {
        $member = $this->requireMember($id);
        $this->requireToken($request, 'association_register_erase' . $id);
        $this->register->pseudonymise($member, $this->actor());

        return $this->toMember($member);
    }

    #[Route('/copy', name: 'app_admin_association_register_copy', methods: ['POST'])]
    public function copy(Request $request, int $id): Response
    {
        $member = $this->requireMember($id);
        $this->requireToken($request, 'association_register_copy' . $id);
        if ($member->isPseudonymised()) {
            return $this->toMember($member);
        }
        $this->exports->logAccessCopy($member, $this->actor());

        $terms = [];
        foreach ($this->offices->termsOf($member) as $term) {
            $terms[] = ['term' => $term, 'state' => $this->offices->state($term)];
        }

        return $this->render('@Association/admin/register/copy.html.twig', [
            'active' => $this->active(),
            'member' => $member,
            'terms' => $terms,
            'notice' => $this->privacy->noticeGivenTo($member),
            'requests' => $this->exports->requestsOf($member),
            'today' => $this->register->today(),
            'adminTabs' => $this->getTabs(),
            'adminTop' => $this->top($member),
        ]);
    }

    private function top(Member $member): AdminTop
    {
        $name = $member->isPseudonymised()
            ? $this->translator->trans('association_admin_register.former_member', ['%number%' => $member->getMemberNumber()])
            : sprintf('%d %s', $member->getMemberNumber(), $member->getDisplayName());

        return new AdminTop(info: [new AdminTopInfoHtml(sprintf('<strong>%s</strong>', htmlspecialchars($name)))], actions: [new AdminTopActionButton(
            label: $this->translator->trans('global.button_back'),
            target: $this->generateUrl('app_admin_association_register_edit', ['id' => $member->getId()]),
            icon: 'arrow-left',
        )]);
    }

    private function requireMember(int $id): Member
    {
        $organization = $this->organizations->current();
        $member = $organization === null ? null : $this->register->find($organization, $id);
        if ($member === null) {
            throw $this->createNotFoundException('Member not found in the current association.');
        }

        return $member;
    }

    private function requireToken(Request $request, string $tokenId): void
    {
        if (!$this->isCsrfTokenValid($tokenId, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }

    private function clicked(FormInterface $form, string $button): bool
    {
        $field = $form->get($button);

        return $field instanceof SubmitButton && $field->isClicked();
    }

    private function toMember(Member $member): Response
    {
        return $this->redirectToRoute('app_admin_association_register_edit', ['id' => $member->getId()]);
    }

    private function actor(): ?User
    {
        $user = $this->getUser();

        return $user instanceof User ? $user : null;
    }
}
