<?php declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Service\Member\ActionException;
use App\Service\Support\RestrictionCases;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/members/{id}/restriction/{restriction}', requirements: ['id' => '\d+', 'restriction' => '[a-z0-9\-]+'])]
#[IsGranted('ROLE_USER')]
final class RestrictionCaseController extends AbstractController
{
    public function __construct(
        private readonly RestrictionCases $cases,
    ) {}

    #[Route('/answer', name: 'app_restriction_case_answer', methods: ['POST'])]
    public function answer(User $member, string $restriction, Request $request): Response
    {
        $this->authorize($member, $restriction, $request);

        $message = trim($request->request->getString('message'));
        if ($message === '') {
            $this->addFlash('error', 'restriction.flash_answer_empty');
        } elseif (!$this->cases->answer($this->getAuthedUser(), $member, $restriction, $message)) {
            $this->addFlash('error', 'restriction.case_no_message');
        }

        return $this->redirectBack($member, $request);
    }

    #[Route('/lift', name: 'app_restriction_case_lift', methods: ['POST'])]
    public function lift(User $member, string $restriction, Request $request): Response
    {
        $this->authorize($member, $restriction, $request);

        try {
            $this->cases->lift($this->getAuthedUser(), $member, $restriction);
        } catch (ActionException) {
            $this->addFlash('error', 'restriction.flash_already_lifted');
        }

        return $this->redirectBack($member, $request);
    }

    private function authorize(User $member, string $restriction, Request $request): void
    {
        if (!$this->isCsrfTokenValid('restriction_case' . $member->getId() . $restriction, $request->request->getString('_token'))) {
            throw new BadRequestHttpException('Invalid CSRF token.');
        }
        if (!$this->cases->mayDecide($this->getAuthedUser(), $member, $restriction)) {
            throw $this->createAccessDeniedException();
        }
    }

    private function redirectBack(User $member, Request $request): Response
    {
        $referer = (string) $request->headers->get('referer');
        if ($referer !== '' && parse_url($referer, PHP_URL_HOST) === $request->getHost()) {
            return $this->redirect($referer);
        }

        return $this->redirectToRoute('app_member_view', ['id' => $member->getId()]);
    }
}
