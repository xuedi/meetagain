<?php declare(strict_types=1);

namespace App\Controller\Profile;

use App\Controller\AbstractController;
use App\Filter\Member\MemberFilterService;
use App\Security\OpenWhileRestricted;
use App\Service\Member\BlockingService;
use App\Service\Member\MessageService;
use App\Service\Member\UserService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/profile')]
#[IsGranted('ROLE_USER')]
final class BlockController extends AbstractController
{
    public function __construct(
        private readonly BlockingService $blockingService,
        private readonly UserService $userService,
        private readonly MemberFilterService $memberFilterService,
        private readonly MessageService $messageService,
    ) {}

    #[Route('/block/{id}', name: 'app_profile_block_user', methods: ['POST'])]
    #[OpenWhileRestricted]
    public function blockUser(Request $request, int $id): Response
    {
        $this->assertToken($request, 'app_profile_block_user' . $id);

        $currentUser = $this->getAuthedUser();
        $targetUser = $this->userService->findUser($id);

        if ($targetUser === null) {
            throw $this->createNotFoundException();
        }

        if ($currentUser->getId() === $targetUser->getId()) {
            $this->addFlash('warning', 'profile.flash_block_self');

            return $this->redirectAfterBlock($request);
        }

        if (!$this->messageService->mayContact($currentUser, $targetUser)) {
            throw $this->createNotFoundException();
        }

        $this->blockingService->block($currentUser, $targetUser);

        if ($request->isXmlHttpRequest()) {
            return new JsonResponse(['success' => true]);
        }

        $this->addFlash('success', 'profile.flash_user_blocked');

        $referer = $request->headers->get('referer');
        if ($referer !== null && str_contains($referer, '/profile/messages/')) {
            return $this->redirectToRoute('app_profile_messages', [
                '_locale' => $request->getLocale(),
            ]);
        }

        return $this->redirectAfterBlock($request);
    }

    #[Route('/unblock/{id}', name: 'app_profile_unblock_user', methods: ['POST'])]
    #[OpenWhileRestricted]
    public function unblockUser(Request $request, int $id): Response
    {
        $this->assertToken($request, 'app_profile_unblock_user' . $id);

        $currentUser = $this->getAuthedUser();
        $targetUser = $this->userService->findUser($id);

        if ($targetUser === null || !$this->blockingService->hasBlocked($currentUser, $targetUser) && !$this->memberFilterService->isMemberAccessible($id)) {
            throw $this->createNotFoundException();
        }

        $this->blockingService->unblock($currentUser, $targetUser);

        if ($request->isXmlHttpRequest()) {
            return new JsonResponse(['success' => true]);
        }

        $this->addFlash('success', 'profile.flash_user_unblocked');

        return $this->redirectToRoute('app_profile_blocked_users', [
            '_locale' => $request->getLocale(),
        ]);
    }

    #[Route('/blocked', name: 'app_profile_blocked_users', methods: ['GET'])]
    public function blockedList(): Response
    {
        $currentUser = $this->getAuthedUser();
        $blockedUsers = $this->blockingService->getBlockedUsers($currentUser);

        return $this->render('profile/config/blocked.html.twig', [
            'blockedUsers' => $blockedUsers,
        ]);
    }

    private function redirectAfterBlock(Request $request): Response
    {
        if (!$this->memberFilterService->isDirectoryAvailable()) {
            return $this->redirectToRoute('app_profile_blocked_users', ['_locale' => $request->getLocale()]);
        }

        return $this->redirectToRoute('app_member', ['_locale' => $request->getLocale(), 'page' => 1]);
    }

    private function assertToken(Request $request, string $tokenId): void
    {
        if (!$this->isCsrfTokenValid($tokenId, (string) $request->request->get('_token'))) {
            throw new BadRequestHttpException('Invalid CSRF token.');
        }
    }
}
