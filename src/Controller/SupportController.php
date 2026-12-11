<?php declare(strict_types=1);

namespace App\Controller;

use App\Emails\Types\SupportNotificationEmail;
use App\Entity\SupportRequest;
use App\Entity\User;
use App\EntityActionDispatcher;
use App\Enum\EntityAction;
use App\Enum\SecurityEventType;
use App\Enum\SupportAudience;
use App\Enum\SupportRequestStatus;
use App\Form\SupportRequestType;
use App\Service\Security\ContentSanitizer;
use App\Service\Security\SecurityService;
use App\Service\Support\AudienceProviderInterface;
use App\Service\Support\ThreadService;
use DateTimeImmutable;
use SensitiveParameter;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Traversable;

final class SupportController extends AbstractController
{
    /**
     * @param Traversable<AudienceProviderInterface> $audienceProviders
     */
    public function __construct(
        private readonly SupportNotificationEmail $supportNotificationEmail,
        #[Autowire(service: 'limiter.support')]
        private readonly RateLimiterFactoryInterface $supportLimiter,
        private readonly SecurityService $securityService,
        private readonly ContentSanitizer $contentSanitizer,
        private readonly ThreadService $threadService,
        private readonly EntityActionDispatcher $entityActionDispatcher,
        #[AutowireIterator(AudienceProviderInterface::class)]
        private readonly Traversable $audienceProviders,
    ) {}

    #[Route('/support', name: 'app_support_redirect')]
    public function supportRedirect(): Response
    {
        return $this->redirectToRoute('app_contact', [], 301);
    }

    #[Route('/contact/verify/{token}', name: 'app_support_email_verify', requirements: ['token' => '[0-9a-f]{64}'], methods: ['GET'])]
    public function verifyEmail(#[SensitiveParameter] string $token): Response
    {
        $confirmed = $this->threadService->confirmEmail($token);
        if (!$confirmed instanceof SupportRequest) {
            throw $this->createNotFoundException();
        }

        return $this->render('support/email_verified.html.twig');
    }

    #[Route('/contact', name: 'app_contact')]
    public function index(Request $request): Response
    {
        $user = $this->getUser();
        $isGuest = !$user instanceof User;

        $fixedAudience = $this->fixedAudience();
        $form = $this->createForm(SupportRequestType::class, null, [
            'guest' => $isGuest,
            'audience_choice' => $fixedAudience === null,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && !$this->supportLimiter->create($request->getClientIp())->consume()->isAccepted()) {
            $this->securityService->event(SecurityEventType::RateLimit, $request, ['limiter' => 'support']);
            return $this->render(
                'rate_limited.html.twig',
                [
                    'message' => 'support.rate_limited_message',
                ],
                new Response('', 429),
            );
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $supportRequest = new SupportRequest();
            $supportRequest->setRequester($isGuest ? null : $user);
            $supportRequest->setAudience($fixedAudience ?? $form->get('audience')->getData());
            $supportRequest->setMessage($this->contentSanitizer->escape((string) $form->get('message')->getData()));
            $supportRequest->setCreatedAt(new DateTimeImmutable());
            $supportRequest->setStatus(SupportRequestStatus::New);
            $supportRequest->setIpAddress($request->getClientIp());
            $supportRequest->setLocale($request->getLocale());

            $token = $this->threadService->openThread($supportRequest, $request->getClientIp());

            $this->entityActionDispatcher->dispatch(EntityAction::CreateSupportRequest, (int) $supportRequest->getId());
            $this->supportNotificationEmail->send(['request' => $supportRequest]);

            if ($token === null) {
                return $this->render('support/submitted.html.twig');
            }

            $this->addFlash('success', 'support.flash_request_received');
            $this->addFlash('action', 'support-form-success');

            return $this->redirectToRoute('app_support_thread', ['token' => $token]);
        }

        return $this->render('support/index.html.twig', ['form' => $form]);
    }

    private function fixedAudience(): ?SupportAudience
    {
        foreach ($this->audienceProviders as $provider) {
            $audience = $provider->getAudience();
            if ($audience !== null) {
                return $audience;
            }
        }

        return null;
    }
}
