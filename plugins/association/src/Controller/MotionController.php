<?php declare(strict_types=1);

namespace Plugin\Association\Controller;

use App\Controller\AbstractController;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\MotionKind;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Form\MotionType;
use Plugin\Association\Service\MotionService;
use Plugin\Association\Service\OrganizationService;
use Plugin\Association\Service\RegisterService;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/association/motions')]
#[IsGranted('ROLE_USER')]
final class MotionController extends AbstractController
{
    public function __construct(
        private readonly OrganizationService $organizations,
        private readonly RegisterService $register,
        private readonly MotionService $motions,
        private readonly TranslatorInterface $translator,
    ) {}

    #[Route('', name: 'app_association_motions', methods: ['GET'])]
    public function index(): Response
    {
        $member = $this->requireMember();

        return $this->page($member, null);
    }

    #[Route('', name: 'app_association_motions_submit', methods: ['POST'])]
    public function submit(Request $request): Response
    {
        $submitted = $request->request->all('motion');
        if (!$this->isCsrfTokenValid(MotionType::CSRF_TOKEN_ID, (string) ($submitted['_token'] ?? ''))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
        $member = $this->requireMember();
        $form = $this->motionForm($member->getOrganization());
        $form->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->page($member, $form);
        }

        /** @var array{kind: MotionKind, title: string, wording: string, reasoning: ?string, urgent?: bool} $data */
        $data = $form->getData();
        $user = $this->getAuthedUser();
        $result = $this->motions->submit($member, $user, $data['kind'], $data['title'], $data['wording'], $data['reasoning'], $data['urgent'] ?? false);
        if ($result instanceof TranslatableMessage) {
            $form->addError(new FormError($result->trans($this->translator)));

            return $this->page($member, $form);
        }
        $this->addFlash('success', 'association_motions.flash_received');

        return $this->redirectToRoute('app_association_motions');
    }

    #[Route('/{id}/withdraw', name: 'app_association_motions_withdraw', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function withdraw(Request $request, int $id): Response
    {
        if (!$this->isCsrfTokenValid('association_motions_withdraw' . $id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
        $member = $this->requireMember();
        $motion = $this->motions->find($member->getOrganization(), $id);
        if ($motion === null || $motion->getMember() !== $member) {
            throw $this->createNotFoundException('Motion not found for this member.');
        }
        $this->motions->withdraw($motion, $this->getAuthedUser());

        return $this->redirectToRoute('app_association_motions');
    }

    private function page(Member $member, ?FormInterface $form): Response
    {
        $organization = $member->getOrganization();
        $window = $this->motions->window($organization);
        $motions = $this->motions->forMember($member);
        $withdrawable = [];
        foreach ($motions as $motion) {
            if ($this->motions->mayWithdraw($motion)) {
                $withdrawable[(int) $motion->getId()] = true;
            }
        }
        $status = $form !== null && $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK;

        return $this->render(
            '@Association/motions/index.html.twig',
            [
                'organization' => $organization,
                'window' => $window,
                'form' => $window['open'] ? $form ?? $this->motionForm($organization) : null,
                'motions' => $motions,
                'withdrawable' => $withdrawable,
            ],
            new Response(status: $status),
        );
    }

    private function motionForm(Organization $organization): FormInterface
    {
        $window = $this->motions->window($organization);

        return $this->createForm(
            MotionType::class,
            ['kind' => MotionKind::Ordinary],
            [
                'action' => $this->generateUrl('app_association_motions_submit'),
                'urgent' => $window['urgentAllowed'],
            ],
        );
    }

    private function requireMember(): Member
    {
        $organization = $this->organizations->currentWhereActive();
        $member = $organization === null ? null : $this->register->linkedMember($organization, $this->getAuthedUser());
        if ($member === null || $member->isFormer($this->register->today())) {
            throw $this->createNotFoundException('No current register entry linked to this account.');
        }

        return $member;
    }
}
