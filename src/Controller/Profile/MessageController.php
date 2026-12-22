<?php declare(strict_types=1);

namespace App\Controller\Profile;

use App\Controller\AbstractController;
use App\Entity\User;
use App\Form\CommentType;
use App\Service\Member\BlockingService;
use App\Service\Member\FriendshipService;
use App\Service\Member\MessageService;
use App\Service\Member\Restrictions;
use App\Service\Member\UserService;
use DateTimeImmutable;
use Knp\Bundle\TimeBundle\DateTimeFormatter;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/profile/messages')]
#[IsGranted('ROLE_USER')]
final class MessageController extends AbstractController
{
    public function __construct(
        private readonly UserService $userService,
        private readonly FriendshipService $friendshipService,
        private readonly BlockingService $blockingService,
        private readonly DateTimeFormatter $dateTimeFormatter,
        private readonly MessageService $messageService,
        private readonly Restrictions $restrictions,
    ) {}

    #[Route('/{id}', name: 'app_profile_messages', methods: ['GET', 'POST'])]
    public function index(Request $request, ?int $id = null): Response
    {
        $form = null;
        $user = $this->getAuthedUser();
        $messages = null;
        $isBlocked = false;

        $conversationPartner = $id === null ? null : $this->userService->findUser($id);
        if ($conversationPartner !== null && !$this->messageService->mayContact($user, $conversationPartner)) {
            throw $this->createNotFoundException();
        }

        if ($conversationPartner !== null) {
            $isBlocked = $this->blockingService->isBlocked($user, $conversationPartner);

            if (!$isBlocked && !$this->restrictions->areInForce($user)) {
                $form = $this->createForm(CommentType::class);
                $form->handleRequest($request);
                if ($form->isSubmitted() && $form->isValid()) {
                    $this->messageService->send($user, $conversationPartner, (string) $form->getData()['comment']);

                    return $this->redirectToRoute('app_profile_messages', ['id' => $id]);
                }
            }
            $messages = $this->messageService->getMessages($user, $conversationPartner);
            $this->messageService->markRead($user, $conversationPartner);
            if (!$this->messageService->hasNewMessages($user)) {
                $request->getSession()->set('hasNewMessage', false);
            }
        }

        $hasBlockedPartner = $conversationPartner !== null && $this->blockingService->hasBlocked($user, $conversationPartner);

        $excludeUserIds = $this->blockingService->getExcludedUserIds($user);

        return $this->render('profile/messages/index.html.twig', [
            'conversationsId' => $id,
            'conversations' => $this->messageService->getConversations($user, $id, $excludeUserIds),
            'messages' => $messages,
            'friends' => array_values(array_filter($this->friendshipService->getFriends($user), fn(User $friend): bool => $this->messageService->mayContact(
                $user,
                $friend,
            ))),
            'user' => $user,
            'form' => $form,
            'isBlocked' => $isBlocked,
            'hasBlockedPartner' => $hasBlockedPartner,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_profile_messages_edit', methods: ['POST'])]
    public function edit(Request $request, int $id): JsonResponse
    {
        if (!$this->isCsrfTokenValid('message_edit', $request->request->getString('_token'))) {
            return new JsonResponse(['error' => 'profile_messages.edit_csrf'], 403);
        }

        $user = $this->getAuthedUser();
        $message = $this->messageService->findEditable($id, $user, new DateTimeImmutable());
        if ($message === null) {
            return new JsonResponse(['error' => 'profile_messages.edit_window_expired'], 403);
        }

        $trimmed = trim($request->request->getString('content'));
        if ($trimmed === '') {
            return new JsonResponse(['error' => 'profile_messages.edit_empty'], 400);
        }
        if (mb_strlen($trimmed) > MessageService::MAX_LENGTH) {
            return new JsonResponse(['error' => 'profile_messages.edit_too_long'], 400);
        }
        $sanitized = $this->messageService->sanitize($trimmed);
        if ($sanitized === $message->getContent()) {
            return new JsonResponse(['error' => 'profile_messages.edit_no_change'], 400);
        }

        $editedAt = new DateTimeImmutable();
        $this->messageService->edit($message, $trimmed, $editedAt);

        return new JsonResponse([
            'id' => $message->getId(),
            'content' => $message->getContent(),
            'html' => $this->renderView('profile/messages/_message_body.html.twig', ['content' => $message->getContent()]),
            'editedAt' => $editedAt->format(DateTimeImmutable::ATOM),
            'editedAtFormatted' => $this->dateTimeFormatter->formatDiff($editedAt),
        ]);
    }
}
