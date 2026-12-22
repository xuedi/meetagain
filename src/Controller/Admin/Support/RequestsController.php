<?php declare(strict_types=1);

namespace App\Controller\Admin\Support;

use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\Actions\AdminTopActionButton;
use App\Admin\Top\Actions\AdminTopActionForm;
use App\Admin\Top\AdminTop;
use App\Admin\Top\Infos\AdminTopInfoHtml;
use App\DateFormat\Kind;
use App\DateFormat\Preference;
use App\Emails\Types\SupportInvitationEmail;
use App\Entity\SupportRequest;
use App\Entity\User;
use App\Enum\SupportChannel;
use App\Form\SupportReplyType;
use App\Service\Support\RequestDetailProviderInterface;
use App\Service\Support\RestrictionCases;
use App\Service\Support\ThreadService;
use App\Service\Support\VisibilityResolver;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Traversable;

#[Route('/admin/support')]
#[IsGranted('ROLE_STEWARD')]
final class RequestsController extends AbstractSupportController implements AdminNavigationInterface, AdminTabsInterface
{
    /**
     * @param Traversable<RequestDetailProviderInterface> $detailProviders
     */
    public function __construct(
        TranslatorInterface $translator,
        private readonly SupportInvitationEmail $supportInvitationEmail,
        private readonly ThreadService $threadService,
        private readonly RestrictionCases $restrictionCases,
        private readonly VisibilityResolver $visibilityResolver,
        #[AutowireIterator(RequestDetailProviderInterface::class)]
        private readonly Traversable $detailProviders,
        private readonly Preference $datePreference,
    ) {
        parent::__construct($translator, 'requests');
    }

    #[Route('', name: 'app_admin_support_list')]
    public function list(): Response
    {
        $requests = $this->visibilityResolver->getVisibleRequests();

        $newCount = 0;
        foreach ($requests as $request) {
            if (!$request->isNew()) {
                continue;
            }

            $newCount++;
        }
        $totalCount = count($requests);

        $info = [
            new AdminTopInfoHtml(sprintf('<strong>%d</strong>&nbsp;%s', $totalCount, $this->translator->trans('admin_support.summary_total_requests'))),
        ];
        $info[] = $newCount > 0
            ? new AdminTopInfoHtml(sprintf(
                '<span class="tag is-warning is-medium">%d&nbsp;%s</span>',
                $newCount,
                $this->translator->trans('admin_support.summary_new_requests'),
            ))
            : new AdminTopInfoHtml(sprintf('<span class="tag is-success is-medium">%s</span>', $this->translator->trans('admin_support.summary_all_read')));

        $adminTop = new AdminTop(info: $info);

        return $this->render('admin/support/list.html.twig', [
            'active' => 'support',
            'requests' => $requests,
            'adminTop' => $adminTop,
            'adminTabs' => $this->getTabs(),
        ]);
    }

    #[Route('/{id}', name: 'app_admin_support_request_show', requirements: ['id' => '\d+'])]
    public function show(int $id): Response
    {
        $request = $this->requireRequest($id);

        $createdAt = $this->datePreference->display($request->getCreatedAt(), Kind::DateTime);
        $status = $request->getStatus();
        $statusLabel = $this->translator->trans($status->label());

        $info = [
            new AdminTopInfoHtml(sprintf('<strong>%s</strong>', $createdAt)),
            new AdminTopInfoHtml(sprintf(
                '<span class="tag %s is-medium">%s</span>',
                $status->tagVariant(),
                htmlspecialchars($statusLabel, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            )),
        ];

        $actions = [];
        if ($request->isNew()) {
            $actions[] = new AdminTopActionForm(
                label: $this->translator->trans('admin_support.button_mark_read'),
                target: $this->generateUrl('app_admin_support_mark_read', ['id' => $request->getId()]),
                csrfTokenId: 'app_admin_support_mark_read' . $request->getId(),
                icon: 'check',
                variant: 'is-warning',
            );
        }
        $actions[] = $request->isResolved()
            ? new AdminTopActionForm(
                label: $this->translator->trans('admin_support.button_reopen_thread'),
                target: $this->generateUrl('app_admin_support_reopen', ['id' => $request->getId()]),
                csrfTokenId: 'app_admin_support_reopen' . $request->getId(),
                icon: 'rotate-left',
                variant: 'is-warning',
            )
            : new AdminTopActionForm(
                label: $this->translator->trans('admin_support.button_resolve_thread'),
                target: $this->generateUrl('app_admin_support_resolve', ['id' => $request->getId()]),
                csrfTokenId: 'app_admin_support_resolve' . $request->getId(),
                icon: 'circle-check',
                variant: 'is-warning',
            );
        $viewer = $this->getUser();
        $requester = $request->getRequester();
        $restriction = $request->getRestriction();
        if ($viewer instanceof User && $requester !== null && $restriction !== null && $this->restrictionCases->mayDecide($viewer, $requester, $restriction)) {
            $actions[] = new AdminTopActionForm(
                label: $this->translator->trans('restriction.button_lift'),
                target: $this->generateUrl('app_restriction_case_lift', ['id' => $requester->getId(), 'restriction' => $restriction]),
                csrfTokenId: 'restriction_case' . $requester->getId() . $restriction,
                icon: 'unlock',
                variant: 'is-warning',
            );
        }
        if ($request->canVouchEmail() && $this->isGranted('ROLE_ADMIN')) {
            $actions[] = new AdminTopActionForm(
                label: $this->translator->trans('admin_support.button_vouch_email'),
                target: $this->generateUrl('app_admin_support_vouch_email', ['id' => $request->getId()]),
                csrfTokenId: 'app_admin_support_vouch_email' . $request->getId(),
                icon: 'envelope-circle-check',
                variant: 'is-warning',
                confirm: $this->translator->trans('admin_support.warning_vouch_email_confirm'),
            );
        }
        $actions[] = new AdminTopActionButton(
            label: $this->translator->trans('admin_support.button_back'),
            target: $this->generateUrl('app_admin_support_list'),
            icon: 'arrow-left',
        );

        $adminTop = new AdminTop(info: $info, actions: $actions);
        $isThread = $request->getChannel() === SupportChannel::Thread;

        return $this->render('admin/support/request_show.html.twig', [
            'active' => 'support',
            'request' => $request,
            'messages' => $this->threadService->getThread($request),
            'details' => $this->collectDetails($request),
            'sameIpRequests' => $this->isGranted('ROLE_ADMIN') ? $this->threadService->findOthersFromSameIp($request) : [],
            'isThread' => $isThread,
            'isOnRestrictionPage' => $this->threadService->isShownOnRestrictionPage($request),
            'viewCount' => $isThread ? $this->threadService->countViews($request) : 0,
            'lastViewAt' => $isThread ? $this->threadService->findLastViewAt($request) : null,
            'adminTop' => $adminTop,
            'adminTabs' => $this->getTabs(),
            'replyForm' => $this->createForm(SupportReplyType::class),
        ]);
    }

    #[Route('/mark-read/{id}', name: 'app_admin_support_mark_read', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function markRead(Request $httpRequest, int $id): Response
    {
        $request = $this->requireRequest($id);
        $this->requireCsrf($httpRequest, 'app_admin_support_mark_read' . $id);

        $this->threadService->markRead($request);

        return $this->redirectToRoute('app_admin_support_list');
    }

    #[Route('/{id}/reply', name: 'app_admin_support_reply', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function reply(Request $httpRequest, int $id): Response
    {
        $request = $this->requireRequest($id);

        $actingAdmin = $this->getUser();
        if (!$actingAdmin instanceof User) {
            throw $this->createAccessDeniedException();
        }

        $form = $this->createForm(SupportReplyType::class);
        $form->handleRequest($httpRequest);
        if (!$form->isSubmitted() || !$form->isValid()) {
            $this->addFlash('error', 'admin_support.flash_reply_invalid');
            return $this->redirectToRoute('app_admin_support_request_show', ['id' => $id]);
        }

        $this->threadService->answer($request, (string) $form->get('response')->getData(), $actingAdmin);
        if ($this->threadService->hasLostRequester($request)) {
            $this->addFlash('error', 'admin_support.flash_reply_no_user');
        }

        return $this->redirectToRoute('app_admin_support_request_show', ['id' => $id]);
    }

    #[Route('/{id}/resolve', name: 'app_admin_support_resolve', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function resolve(Request $httpRequest, int $id): Response
    {
        $request = $this->requireRequest($id);
        $this->requireCsrf($httpRequest, 'app_admin_support_resolve' . $id);

        $this->threadService->resolve($request);

        return $this->redirectToRoute('app_admin_support_request_show', ['id' => $id]);
    }

    #[Route('/{id}/reopen', name: 'app_admin_support_reopen', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function reopen(Request $httpRequest, int $id): Response
    {
        $request = $this->requireRequest($id);
        $this->requireCsrf($httpRequest, 'app_admin_support_reopen' . $id);

        $this->threadService->reopen($request);

        return $this->redirectToRoute('app_admin_support_request_show', ['id' => $id]);
    }

    #[Route('/{id}/invite-admins', name: 'app_admin_support_invite_admins', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function inviteAdmins(Request $httpRequest, int $id): Response
    {
        $request = $this->requireRequest($id);
        $this->requireCsrf($httpRequest, 'app_admin_support_invite_admins' . $id);

        $steward = $this->getUser();
        if (!$steward instanceof User) {
            throw $this->createAccessDeniedException();
        }

        if (!$request->canInviteAdmins()) {
            return $this->redirectToRoute('app_admin_support_request_show', ['id' => $id]);
        }

        $this->threadService->inviteAdmins($request, $steward);
        $this->supportInvitationEmail->send(['request' => $request]);

        $this->addFlash('success', 'admin_support.flash_admins_invited');

        return $this->redirectToRoute('app_admin_support_request_show', ['id' => $id]);
    }

    #[Route('/{id}/vouch-email', name: 'app_admin_support_vouch_email', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function vouchEmail(Request $httpRequest, int $id): Response
    {
        $request = $this->requireRequest($id);
        $this->requireCsrf($httpRequest, 'app_admin_support_vouch_email' . $id);

        $admin = $this->getUser();
        if (!$admin instanceof User) {
            throw $this->createAccessDeniedException();
        }

        if ($request->canVouchEmail()) {
            $this->threadService->vouchForEmail($request, $admin);
        }

        return $this->redirectToRoute('app_admin_support_request_show', ['id' => $id]);
    }

    /**
     * @return array<string, string>
     */
    private function collectDetails(SupportRequest $request): array
    {
        $details = [];
        foreach ($this->detailProviders as $provider) {
            $details = [...$details, ...$provider->getDetails($request)];
        }

        return $details;
    }

    private function requireRequest(int $id): SupportRequest
    {
        $request = $this->threadService->findRequest($id);
        if (!$request instanceof SupportRequest || !$this->visibilityResolver->canView($request)) {
            throw $this->createNotFoundException();
        }

        return $request;
    }

    private function requireCsrf(Request $httpRequest, string $intention): void
    {
        if (!$this->isCsrfTokenValid($intention, (string) $httpRequest->request->get('_token'))) {
            throw new BadRequestHttpException('Invalid CSRF token.');
        }
    }
}
