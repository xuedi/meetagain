<?php declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\User;
use App\Security\OpenWhileRestricted;
use App\Service\Http\NavigationDetector;
use App\Service\Member\Restrictions;
use Override;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class RestrictionSubscriber implements EventSubscriberInterface
{
    public const string ERROR_CODE = 'account_restricted';

    public function __construct(
        private Restrictions $restrictions,
        private Security $security,
        private NavigationDetector $navigation,
        private UrlGeneratorInterface $urlGenerator,
    ) {}

    #[Override]
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::CONTROLLER => 'onKernelController'];
    }

    public function onKernelController(ControllerEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || $request->isMethodSafe()) {
            return;
        }
        if ($event->getAttributes(OpenWhileRestricted::class) !== []) {
            return;
        }
        $user = $this->security->getUser();
        if (!$user instanceof User || !$this->restrictions->areInForce($user)) {
            return;
        }

        $response = $this->refuse($request);
        $event->setController(static fn(): Response => $response);
    }

    private function refuse(Request $request): Response
    {
        $url = $this->urlGenerator->generate('app_profile_config_restricted', [], UrlGeneratorInterface::ABSOLUTE_URL);
        if ($request->attributes->getBoolean('_stateless') || !$this->navigation->isNavigation($request)) {
            return new JsonResponse(['error' => self::ERROR_CODE, 'url' => $url], Response::HTTP_FORBIDDEN);
        }

        $session = $request->getSession();
        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add('warning', 'restriction.flash_refused');
        }

        return new RedirectResponse($url);
    }
}
