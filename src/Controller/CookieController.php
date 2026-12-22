<?php declare(strict_types=1);

namespace App\Controller;

use App\Entity\Session\Consent;
use App\Enum\ConsentType;
use App\Form\CookieConsentType;
use App\Security\OpenWhileRestricted;
use App\Service\Config\LocaleCookieService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/cookie')]
final class CookieController extends AbstractController
{
    public function __construct(
        private readonly LocaleCookieService $localeCookieService,
    ) {}

    #[Route('/', name: 'app_cookie', methods: ['GET', 'POST'])]
    #[OpenWhileRestricted]
    public function index(Request $request): Response
    {
        $consent = Consent::getBySession($request->getSession());

        $form = $this->createForm(CookieConsentType::class, null, [
            'cookies_granted' => $consent->getCookies() === ConsentType::Granted,
            'osm_granted' => $consent->getOsm() === ConsentType::Granted,
            'external_media_granted' => $consent->getExternalMedia() === ConsentType::Granted,
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();

            $consent->setCookies($data['cookies'] ? ConsentType::Granted : ConsentType::Denied);
            $consent->setOsm($data['cookies'] && $data['osm'] ? ConsentType::Granted : ConsentType::Denied);
            $consent->setExternalMedia($data['cookies'] && $data['external_media'] ? ConsentType::Granted : ConsentType::Denied);

            $consent->save($request->getSession());

            $response = $this->redirectToRoute('app_cookie');

            // Always persist the choice as functional preference cookies - a rejection included.
            // The banner reads these client-side; clearing them on deny reopened it in a loop.
            foreach ($consent->getHtmlCookies() as $cookie) {
                $response->headers->setCookie($cookie);
            }
            if ($consent->getCookies() === ConsentType::Granted) {
                $response->headers->setCookie($this->localeCookieService->createCookie($request->getLocale()));
            }

            return $response;
        }

        return $this->render('cookie/index.html.twig', [
            'form' => $form,
            'consent' => $consent,
        ]);
    }

    #[Route('/consent', name: 'app_cookie_consent_fragment', methods: ['GET'])]
    public function consentFragment(Request $request): Response
    {
        if (!$request->isXmlHttpRequest()) {
            return $this->redirectToRoute('app_cookie');
        }

        $consent = $request->hasPreviousSession() ? Consent::getBySession($request->getSession()) : new Consent();

        $response = new Response($this->renderView('cookie/_consent_body.html.twig', [
            'osmGranted' => $consent->getOsm() === ConsentType::Granted,
            'externalMediaGranted' => $consent->getExternalMedia() === ConsentType::Granted,
        ]));
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }
}
