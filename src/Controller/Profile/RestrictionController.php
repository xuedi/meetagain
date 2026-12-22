<?php declare(strict_types=1);

namespace App\Controller\Profile;

use App\Controller\AbstractController;
use App\Enum\SecurityEventType;
use App\Form\SupportRequestType;
use App\Security\OpenWhileRestricted;
use App\Service\Member\Restriction;
use App\Service\Member\Restrictions;
use App\Service\Security\SecurityService;
use App\Service\Support\RestrictionConversation;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/profile/config/restricted')]
#[IsGranted('ROLE_USER')]
final class RestrictionController extends AbstractController
{
    public function __construct(
        private readonly Restrictions $restrictions,
        private readonly RestrictionConversation $conversation,
        private readonly FormFactoryInterface $formFactory,
        private readonly SecurityService $securityService,
        #[Autowire(service: 'limiter.support')]
        private readonly RateLimiterFactoryInterface $supportLimiter,
    ) {}

    #[Route('', name: 'app_profile_config_restricted', methods: ['GET'])]
    public function index(): Response
    {
        if ($this->restrictions->of($this->getAuthedUser()) === []) {
            return $this->redirectToRoute('app_profile_config');
        }

        return $this->renderSection();
    }

    #[Route('/{id}/message', name: 'app_profile_config_restricted_message', requirements: ['id' => '[a-z0-9\-]+'], methods: ['POST'])]
    #[OpenWhileRestricted]
    public function message(string $id, Request $request): Response
    {
        $user = $this->getAuthedUser();
        $restriction = $this->findOpenToMessages($id);
        if ($restriction === null) {
            return $this->redirectToRoute('app_profile_config_restricted');
        }

        if ($this->conversation->isAwaitingAnswer($user, $restriction)) {
            $this->addFlash('error', 'support.flash_thread_awaiting_answer');

            return $this->redirectToRoute('app_profile_config_restricted');
        }

        $form = $this->messageForm($restriction);
        $form->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->renderSection($form, $restriction->id);
        }
        if (!$this->supportLimiter->create($request->getClientIp())->consume()->isAccepted()) {
            $this->securityService->event(SecurityEventType::RateLimit, $request, ['limiter' => 'support']);

            return $this->render('rate_limited.html.twig', ['message' => 'support.rate_limited_message'], new Response('', Response::HTTP_TOO_MANY_REQUESTS));
        }

        $this->conversation->write($user, $restriction, (string) $form->get('message')->getData(), $request);

        return $this->redirectToRoute('app_profile_config_restricted');
    }

    private function findOpenToMessages(string $id): ?Restriction
    {
        foreach ($this->restrictions->of($this->getAuthedUser()) as $restriction) {
            if ($restriction->id === $id && $restriction->resolveUrl === null) {
                return $restriction;
            }
        }

        return null;
    }

    private function messageForm(Restriction $restriction): FormInterface
    {
        return $this->formFactory->createNamed('restriction_' . str_replace('-', '_', $restriction->id), SupportRequestType::class, null, [
            'guest' => false,
            'audience_choice' => false,
            'action' => $this->generateUrl('app_profile_config_restricted_message', ['id' => $restriction->id]),
        ]);
    }

    private function renderSection(?FormInterface $submitted = null, ?string $submittedId = null): Response
    {
        $user = $this->getAuthedUser();
        $restrictions = $this->restrictions->of($user);
        $forms = [];
        $conversations = [];
        foreach ($restrictions as $restriction) {
            if ($restriction->resolveUrl !== null) {
                continue;
            }
            $conversations[$restriction->id] = $this->conversation->messages($user, $restriction);
            if ($this->conversation->isAwaitingAnswer($user, $restriction)) {
                continue;
            }
            $form = $restriction->id === $submittedId ? $submitted : null;
            $forms[$restriction->id] = ($form ?? $this->messageForm($restriction))->createView();
        }

        return $this->render(
            'profile/config/restricted.html.twig',
            [
                'restrictions' => $restrictions,
                'forms' => $forms,
                'conversations' => $conversations,
            ],
            new Response('', $submitted === null ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY),
        );
    }
}
