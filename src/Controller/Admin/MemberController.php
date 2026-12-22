<?php declare(strict_types=1);

namespace App\Controller\Admin;

use App\Admin\Navigation\AdminLink;
use App\Admin\Navigation\AdminNavigationConfig;
use App\Admin\Navigation\AdminNavigationInterface;
use App\Entity\User;
use App\Enum\UserRole;
use App\Enum\UserStatus;
use App\Filter\Admin\Member\AdminMemberListFilterService;
use App\Security\Permission\Attribute\PermissionAttribute;
use App\Service\Member\ActionException;
use App\Service\Member\ActionFailure;
use App\Service\Member\UserService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AuthenticationCredentialsNotFoundException;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/member')]
#[IsGranted('ROLE_STEWARD')]
final class MemberController extends AbstractController implements AdminNavigationInterface
{
    public function __construct(
        private readonly AdminMemberListFilterService $filterService,
        private readonly UserService $userService,
    ) {}

    public function getAdminNavigation(): ?AdminNavigationConfig
    {
        return new AdminNavigationConfig(
            section: 'admin_shell.section_content',
            links: [
                new AdminLink(label: 'admin_shell.menu_member', route: 'app_admin_member', active: 'member', role: 'ROLE_STEWARD'),
            ],
            sectionPriority: 50,
        );
    }

    #[Route('', name: 'app_admin_member')]
    public function list(): Response
    {
        $filterResult = $this->filterService->getUserIdFilter();
        $users = $this->userService->findAllForAdmin($filterResult->getUserIds());

        return $this->render('admin/member/list.html.twig', [
            'active' => 'member',
            'users' => $users,
        ]);
    }

    #[Route('/edit/{id}', name: 'app_admin_member_edit', methods: ['GET'])]
    public function edit(User $user): Response
    {
        $this->denyAccessUnlessGranted(PermissionAttribute::MEMBER_VIEW, $user);

        if (!$this->filterService->isMemberAccessible($user->getId())) {
            throw $this->createNotFoundException('Member not found in current context.');
        }

        return $this->render('admin/member/edit.html.twig', [
            'active' => 'member',
            'user' => $user,
        ]);
    }

    #[Route('/delete/{id}', name: 'app_admin_member_delete', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function delete(User $user, Request $request): Response
    {
        $this->denyAccessUnlessGranted(PermissionAttribute::MEMBER_DELETE, $user);
        $this->assertAccessible($user);

        if (!$this->isCsrfTokenValid('delete' . $user->getId(), (string) $request->request->get('_token'))) {
            throw new BadRequestHttpException('Invalid CSRF token.');
        }

        try {
            $this->userService->requestDeletion($this->getAuthedUser(), $user);
        } catch (ActionException $e) {
            $this->handleFailure($e);
        }

        return $this->redirectToRoute('app_admin_member');
    }

    #[Route('/{id}/set-role/{role}', name: 'app_admin_member_set_role', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function setRole(User $user, string $role, Request $request): Response
    {
        $this->denyAccessUnlessGranted(PermissionAttribute::MEMBER_ROLE_UPDATE, $user);

        if ($user->getId() === $this->getAuthedUser()->getId()) {
            return $this->redirectToRoute('app_admin_member_edit', ['id' => $user->getId()]);
        }

        $this->assertAccessible($user);

        if (!in_array($role, UserService::ALLOWED_ROLES, true)) {
            throw new BadRequestHttpException('Invalid role.');
        }

        if (!$this->isCsrfTokenValid('member_set_role_' . $user->getId(), (string) $request->request->get('_token'))) {
            return $this->redirectToRoute('app_admin_member_edit', ['id' => $user->getId()]);
        }

        $newRole = UserRole::from(strtoupper($role));

        try {
            $this->userService->changeRole($this->getAuthedUser(), $user, $newRole);
        } catch (ActionException $e) {
            $this->handleFailure($e);
        }

        return $this->redirectToRoute('app_admin_member_edit', ['id' => $user->getId()]);
    }

    #[Route('/{id}/toggle/{flag}', name: 'app_admin_member_toggle_flag', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function toggleFlag(User $user, string $flag, Request $request): Response
    {
        $this->denyAccessUnlessGranted(PermissionAttribute::MEMBER_UPDATE, $user);
        $this->assertAccessible($user);

        if (!in_array($flag, UserService::ALLOWED_FLAGS, true)) {
            throw new BadRequestHttpException('Invalid flag.');
        }

        if (!$this->isCsrfTokenValid('member_toggle_' . $user->getId() . '_' . $flag, (string) $request->request->get('_token'))) {
            return $this->redirectToRoute('app_admin_member_edit', ['id' => $user->getId()]);
        }

        try {
            match ($flag) { 'verified' => $this->userService->toggleVerified($this->getAuthedUser(), $user) };
        } catch (ActionException $e) {
            $this->handleFailure($e);
        }

        return $this->redirectToRoute('app_admin_member_edit', ['id' => $user->getId()]);
    }

    #[Route('/{id}/restrict', name: 'app_admin_member_restrict', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function restrict(User $user, Request $request): Response
    {
        $this->denyAccessUnlessGranted(PermissionAttribute::MEMBER_UPDATE, $user);
        $this->assertAccessible($user);

        if (!$this->isCsrfTokenValid('member_restrict_' . $user->getId(), $request->request->getString('_token'))) {
            throw new BadRequestHttpException('Invalid CSRF token.');
        }

        try {
            $this->userService->restrict($this->getAuthedUser(), $user, $request->request->getString('reason'));
        } catch (ActionException $e) {
            $this->handleFailure($e);
        }

        return $this->redirectToRoute('app_admin_member_edit', ['id' => $user->getId()]);
    }

    #[Route('/{id}/set-status/{status}', name: 'app_admin_member_set_status', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function setStatus(User $user, string $status, Request $request): Response
    {
        $this->denyAccessUnlessGranted(PermissionAttribute::MEMBER_STATUS_UPDATE, $user);
        $this->assertAccessible($user);

        if (!is_numeric($status)) {
            throw new BadRequestHttpException('Invalid status.');
        }
        $newStatus = UserStatus::tryFrom((int) $status);
        if ($newStatus === null) {
            throw new BadRequestHttpException('Invalid status.');
        }

        if (!$this->isCsrfTokenValid('member_set_status_' . $user->getId(), (string) $request->request->get('_token'))) {
            return $this->redirectToRoute('app_admin_member_edit', ['id' => $user->getId()]);
        }

        try {
            $this->userService->transitionStatus($this->getAuthedUser(), $user, $newStatus);
        } catch (ActionException $e) {
            $this->handleFailure($e);
        }

        return $this->redirectToRoute('app_admin_member_edit', ['id' => $user->getId()]);
    }

    private function getAuthedUser(): User
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw new AuthenticationCredentialsNotFoundException('Should never happen, see: config/packages/security.yaml');
        }

        return $user;
    }

    private function assertAccessible(User $user): void
    {
        if (!$this->filterService->isMemberAccessible($user->getId())) {
            throw $this->createNotFoundException('Member not found in current context.');
        }
    }

    private function handleFailure(ActionException $e): void
    {
        match ($e->failure) {
            ActionFailure::SystemUser => throw $this->createAccessDeniedException('Cannot modify system users.'),
            ActionFailure::DeletionBlocked => $this->addFlash('error', $e->getMessage()),
            ActionFailure::Erased => $this->addFlash('error', 'admin_member.flash_restore_erased'),
            ActionFailure::AdminTarget => $this->addFlash('error', 'restriction.flash_admin_target'),
            ActionFailure::MissingReason => $this->addFlash('error', 'restriction.flash_missing_reason'),
            default => null,
        };
    }
}
