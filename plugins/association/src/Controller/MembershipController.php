<?php declare(strict_types=1);

namespace Plugin\Association\Controller;

use App\Controller\AbstractController;
use App\Entity\User;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Form\ClaimType;
use Plugin\Association\Privacy\Consent;
use Plugin\Association\Service\AssemblyService;
use Plugin\Association\Service\BulletinService;
use Plugin\Association\Service\ClaimService;
use Plugin\Association\Service\OfficeService;
use Plugin\Association\Service\OrganizationService;
use Plugin\Association\Service\OverviewService;
use Plugin\Association\Service\PrivacyService;
use Plugin\Association\Service\RegisterService;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/association')]
final class MembershipController extends AbstractController
{
    public function __construct(
        private readonly OrganizationService $organizations,
        private readonly RegisterService $register,
        private readonly ClaimService $claims,
        private readonly OfficeService $offices,
        private readonly OverviewService $overview,
        private readonly BulletinService $bulletins,
        private readonly PrivacyService $privacy,
        private readonly AssemblyService $assemblies,
    ) {}

    #[Route('', name: 'app_association', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function index(): Response
    {
        return $this->page($this->requireOrganization(), $this->getAuthedUser(), null);
    }

    #[Route('/privacy', name: 'app_association_privacy', methods: ['GET'])]
    public function privacy(): Response
    {
        $notice = $this->privacy->latest($this->requireOrganization());
        if ($notice === null) {
            throw $this->createNotFoundException('No privacy notice published in this scope.');
        }

        return $this->render('@Association/membership/privacy.html.twig', ['notice' => $notice]);
    }

    #[Route('/claim', name: 'app_association_claim', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function claim(Request $request): Response
    {
        $form = $this->claimForm();
        $submitted = $request->request->all($form->getName());
        if (!$this->isCsrfTokenValid(ClaimType::CSRF_TOKEN_ID, (string) ($submitted['_token'] ?? ''))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $organization = $this->requireOrganization();
        $user = $this->getAuthedUser();
        $form->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->page($organization, $user, $form);
        }

        /** @var array{firstName: string, lastName: string, memberNumber: ?int, note: ?string} $data */
        $data = $form->getData();
        $this->claims->submit($organization, $user, $data['firstName'], $data['lastName'], $data['memberNumber'], $data['note']);
        $this->addFlash('success', 'association_membership.flash_claim_sent');

        return $this->redirectToRoute('app_association');
    }

    #[Route('/claim/withdraw', name: 'app_association_claim_withdraw', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function withdraw(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('association_claim_withdraw', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
        $organization = $this->requireOrganization();

        $claim = $this->claims->ownClaim($organization, $this->getAuthedUser());
        if ($claim !== null) {
            $this->claims->withdraw($claim);
        }

        return $this->redirectToRoute('app_association');
    }

    #[Route('/consent/{kind}', name: 'app_association_consent', requirements: ['kind' => 'listing|photos|publication'], methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function consent(Request $request, Consent $kind): Response
    {
        if (!$this->isCsrfTokenValid($kind->csrfTokenId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
        $organization = $this->requireOrganization();
        $user = $this->getAuthedUser();

        $member = $this->register->linkedMember($organization, $user);
        if ($member === null || $member->isFormer($this->register->today())) {
            throw $this->createNotFoundException('No current register entry linked to this account.');
        }
        $given = $this->register->consentOn($member, $kind) === null;
        $this->register->setConsent($member, $kind, $given, $user);

        if ($request->isXmlHttpRequest()) {
            return new JsonResponse(['newStatus' => $given]);
        }

        return $this->redirectToRoute('app_profile_config');
    }

    private function page(Organization $organization, User $user, ?FormInterface $form): Response
    {
        $today = $this->register->today();
        $member = $this->register->linkedMember($organization, $user);
        $claim = $member === null ? $this->claims->ownClaim($organization, $user) : null;
        $mayClaim = $member === null && $claim === null && $this->claims->mayClaim($organization, $user);

        $terms = [];
        if ($member !== null) {
            foreach ($this->offices->termsOf($member) as $term) {
                $terms[] = ['term' => $term, 'state' => $this->offices->state($term)];
            }
        }

        $current = $this->register->current($organization);
        $membersArea = $this->overview->seesMembersArea($member, $today);
        $meetingReport = $membersArea ? $this->bulletins->latestMeetingReport($organization, $today) : null;
        $response = new Response(status: $form !== null && $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);

        return $this->render(
            '@Association/membership/index.html.twig',
            [
                'organization' => $organization,
                'member' => $member,
                'terms' => $terms,
                'claim' => $claim,
                'form' => $mayClaim ? $form ?? $this->claimForm() : null,
                'today' => $today,
                'isBoard' => $this->overview->isBoard(),
                'membersArea' => $membersArea,
                'bylaws' => $this->overview->bylaws($organization, $today),
                'holders' => $this->offices->currentHolders($organization),
                'representation' => $this->offices->representation($organization),
                'figures' => $this->overview->figures($current, $today),
                'meetingReport' => $meetingReport,
                'assembly' => $membersArea ? $this->assemblies->nextConvened($organization) : null,
                'timeline' => $membersArea ? $this->overview->timeline($organization, $today, $meetingReport) : [],
                'directory' => $membersArea ? $this->overview->directory($current) : null,
                'consents' => $member === null ? [] : $this->register->consentStates($member),
                'notice' => $this->privacy->latest($organization),
            ],
            $response,
        );
    }

    private function claimForm(): FormInterface
    {
        return $this->createForm(ClaimType::class, null, ['action' => $this->generateUrl('app_association_claim')]);
    }

    private function requireOrganization(): Organization
    {
        $organization = $this->organizations->currentWhereActive();
        if ($organization === null) {
            throw $this->createNotFoundException('No association in this scope.');
        }

        return $organization;
    }
}
