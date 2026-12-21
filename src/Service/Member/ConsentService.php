<?php declare(strict_types=1);

namespace App\Service\Member;

use App\Entity\Session\Consent;
use App\Enum\ConsentType;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

readonly class ConsentService
{
    public function __construct(
        private RequestStack $requestStack,
    ) {}

    public function getShowOsm(): bool
    {
        $session = $this->requestStack->getCurrentRequest()?->getSession();
        if (!$session instanceof SessionInterface) {
            return true;
        }

        return Consent::getBySession($session)->getOsm() === ConsentType::Granted;
    }

    public function setShowOsm(bool $granted, ?Response $response = null): void
    {
        $session = $this->requestStack->getCurrentRequest()?->getSession();
        if (!$session instanceof SessionInterface) {
            return;
        }

        $consent = $this->current($session);
        $consent->setOsm($granted ? ConsentType::Granted : ConsentType::Denied);
        $consent->save($session);

        if ($response === null) {
            return;
        }

        foreach ($consent->getHtmlCookies() as $cookie) {
            $response->headers->setCookie($cookie);
        }
    }

    public function getShowExternalMedia(): bool
    {
        $session = $this->requestStack->getCurrentRequest()?->getSession();
        if (!$session instanceof SessionInterface) {
            return false;
        }

        return Consent::getBySession($session)->getExternalMedia() === ConsentType::Granted;
    }

    public function setShowExternalMedia(bool $granted, ?Response $response = null): void
    {
        $session = $this->requestStack->getCurrentRequest()?->getSession();
        if (!$session instanceof SessionInterface) {
            return;
        }

        $consent = $this->current($session);
        $consent->setExternalMedia($granted ? ConsentType::Granted : ConsentType::Denied);
        $consent->save($session);

        if ($response === null) {
            return;
        }

        foreach ($consent->getHtmlCookies() as $cookie) {
            $response->headers->setCookie($cookie);
        }
    }

    private function current(SessionInterface $session): Consent
    {
        $consent = Consent::getBySession($session);
        $request = $this->requestStack->getCurrentRequest();
        if ($request !== null) {
            $consent->fillUnknownFrom(Consent::createByCookies($request->cookies));
        }

        return $consent;
    }
}
