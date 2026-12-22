<?php declare(strict_types=1);

namespace App\Service\Support;

use App\Entity\SupportMessage;
use App\Entity\SupportRequest;
use App\Entity\User;
use App\Repository\SupportMessageRepository;
use App\Repository\SupportRequestRepository;
use App\Service\Member\Restriction;
use Symfony\Component\HttpFoundation\Request;

final readonly class RestrictionConversation
{
    public function __construct(
        private SupportRequestRepository $requests,
        private SupportMessageRepository $messages,
        private ThreadService $threads,
        private RequestOpener $opener,
    ) {}

    /**
     * @return list<SupportMessage> oldest first, only what was written since the restriction began
     */
    public function messages(User $member, Restriction $restriction): array
    {
        return $this->messages->findAboutRestriction($member, $restriction->id, $restriction->since);
    }

    public function isAnswered(User $member, Restriction $restriction): bool
    {
        return array_last($this->messages($member, $restriction))?->isFromAdmin() === true;
    }

    public function isAwaitingAnswer(User $member, Restriction $restriction): bool
    {
        $request = $this->openRequest($member, $restriction);

        return $request !== null && $this->threads->isAwaitingAnswer($request);
    }

    public function write(User $member, Restriction $restriction, string $message, Request $request): void
    {
        $open = $this->openRequest($member, $restriction);
        if ($open === null || $this->threads->isFull($open)) {
            $this->opener->open($member, $restriction->audience, $message, $request, $restriction->id);

            return;
        }

        $this->threads->postRequesterMessage($open, $message, $request->getClientIp());
    }

    public function newestRequest(User $member, Restriction $restriction): ?SupportRequest
    {
        $newest = $this->requests->findOneBy(['requester' => $member, 'restriction' => $restriction->id], ['id' => 'DESC']);

        return $restriction->since !== null && $newest?->getCreatedAt() < $restriction->since ? null : $newest;
    }

    private function openRequest(User $member, Restriction $restriction): ?SupportRequest
    {
        $newest = $this->newestRequest($member, $restriction);

        return $newest?->isResolved() === true ? null : $newest;
    }
}
