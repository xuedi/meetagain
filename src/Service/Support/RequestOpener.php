<?php declare(strict_types=1);

namespace App\Service\Support;

use App\Emails\Types\SupportNotificationEmail;
use App\Entity\SupportRequest;
use App\Entity\User;
use App\EntityActionDispatcher;
use App\Enum\EntityAction;
use App\Enum\SupportAudience;
use App\Enum\SupportRequestStatus;
use App\Service\Security\ContentSanitizer;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;

readonly class RequestOpener
{
    public function __construct(
        private ContentSanitizer $contentSanitizer,
        private ThreadService $threadService,
        private EntityActionDispatcher $entityActionDispatcher,
        private SupportNotificationEmail $notificationEmail,
        private ClockInterface $clock,
    ) {}

    /**
     * @return string|null the token of the thread page; null for a member, who reads the answer while signed in
     */
    public function open(?User $requester, SupportAudience $audience, string $message, Request $request, ?string $restriction = null): ?string
    {
        $supportRequest = new SupportRequest();
        $supportRequest->setRequester($requester);
        $supportRequest->setAudience($audience);
        $supportRequest->setRestriction($restriction);
        $supportRequest->setMessage($this->contentSanitizer->escape($message));
        $supportRequest->setCreatedAt($this->clock->now());
        $supportRequest->setStatus(SupportRequestStatus::New);
        $supportRequest->setIpAddress($request->getClientIp());
        $supportRequest->setLocale($request->getLocale());

        $token = $this->threadService->openThread($supportRequest, $request->getClientIp());

        $this->entityActionDispatcher->dispatch(EntityAction::CreateSupportRequest, (int) $supportRequest->getId());
        $this->notificationEmail->send(['request' => $supportRequest]);

        return $token;
    }
}
