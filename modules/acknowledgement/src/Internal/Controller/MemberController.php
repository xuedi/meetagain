<?php declare(strict_types=1);

namespace Module\Acknowledgement\Internal\Controller;

use App\Controller\AbstractController;
use App\Entity\User;
use App\Security\OpenWhileRestricted;
use App\Service\Notification\User\ReviewService;
use Module\Acknowledgement\Contract\Outcome;
use Module\Acknowledgement\Contract\PageSourceInterface;
use Module\Acknowledgement\Internal\Answers;
use Module\Acknowledgement\Internal\Comparison\Comparator;
use Module\Acknowledgement\Internal\Comparison\LocaleDiff;
use Module\Acknowledgement\Internal\Entity\Version;
use Module\Acknowledgement\Internal\History;
use Module\Acknowledgement\Internal\Refusal;
use Module\Acknowledgement\Internal\Watchlist;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/review/page-version')]
#[IsGranted('ROLE_USER')]
final class MemberController extends AbstractController
{
    public function __construct(
        private readonly History $history,
        private readonly Answers $answers,
        private readonly Watchlist $watchlist,
        private readonly Comparator $comparator,
        private readonly PageSourceInterface $source,
        private readonly ReviewService $reviews,
        private readonly Refusal $refusal,
    ) {}

    #[Route('/{id}', name: 'app_review_page_version', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id, Request $request, #[CurrentUser] User $user): Response
    {
        $version = $this->history->find($id);
        if ($version === null) {
            throw $this->createNotFoundException();
        }
        $isAsked = $this->answers->isAsked($version, $user);
        $mayAccept = $this->answers->mayAnswer($version, $user, Outcome::Acknowledged);
        $record = $mayAccept ? null : $this->answers->find($version, $user);
        if ($record === null && !$mayAccept) {
            throw $this->createNotFoundException();
        }

        $locale = $record?->getLocale() ?? $version->localeFor($user->getLocale());
        $previous = $version->isShowDiff() ? $this->answers->comparable($version, $user, $locale) : null;
        $isDiffWanted = $previous !== null && $request->query->getBoolean('changes');

        return $this->render('@Acknowledgement/member/show.html.twig', [
            'version' => $version,
            'title' => $this->watchlist->versionTitle($version, $locale),
            'record' => $record,
            'previous' => $previous,
            'mayDecline' => $isAsked,
            'isMandatory' => $this->refusal->wouldRestrict($version, $user),
            'diff' => $isDiffWanted ? $this->diff($previous, $version, $locale) : null,
            'body' => $this->source->render($locale, $version->getContent()->locales[$locale]->blocks ?? []),
        ]);
    }

    #[Route('/{id}/acknowledge', name: 'app_review_page_version_acknowledge', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[OpenWhileRestricted]
    public function acknowledge(int $id, Request $request, #[CurrentUser] User $user): Response
    {
        return $this->answer($id, $request, $user, Outcome::Acknowledged);
    }

    #[Route('/{id}/decline', name: 'app_review_page_version_decline', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[OpenWhileRestricted]
    public function decline(int $id, Request $request, #[CurrentUser] User $user): Response
    {
        return $this->answer($id, $request, $user, Outcome::Declined);
    }

    private function answer(int $id, Request $request, User $user, Outcome $outcome): Response
    {
        if (!$this->isCsrfTokenValid('page_version_' . $outcome->value . $id, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        if ($this->answers->answer($id, $user, $outcome)) {
            $this->addFlash('success', 'review_page_version.flash_answered');
        } else {
            $this->addFlash('warning', 'review_page_version.flash_unchanged');
        }
        $isMoreWaiting = $this->reviews->countForUser($user) > 0;

        return $this->redirectToRoute($isMoreWaiting ? 'app_profile_review' : 'app_default');
    }

    private function diff(Version $previous, Version $version, string $locale): ?LocaleDiff
    {
        $before = $previous->getContent()->locales[$locale] ?? null;

        return $before === null ? null : $this->comparator->compareLocale($before, $version->getContent()->locales[$locale] ?? null);
    }
}
