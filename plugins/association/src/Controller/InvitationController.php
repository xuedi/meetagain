<?php declare(strict_types=1);

namespace Plugin\Association\Controller;

use App\Controller\AbstractController;
use App\Entity\User;
use App\Security\OpenWhileRestricted;
use Plugin\Association\Entity\Invitation;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Service\InvitationService;
use Plugin\Association\Service\OrganizationService;
use Plugin\Association\Service\PrivacyService;
use Plugin\Association\Service\RegisterService;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/association/invitation/{token}', requirements: ['token' => InvitationService::TOKEN_PATTERN])]
final class InvitationController extends AbstractController
{
    public const string STATE_INVALID = 'invalid';
    public const string STATE_GUEST = 'guest';
    public const string STATE_LINKED = 'linked';
    public const string STATE_OUTSIDE = 'outside';
    public const string STATE_READY = 'ready';

    public function __construct(
        private readonly OrganizationService $organizations,
        private readonly InvitationService $invitations,
        private readonly RegisterService $register,
        private readonly PrivacyService $privacy,
    ) {}

    #[Route('', name: 'app_association_invitation', methods: ['GET'])]
    public function show(Request $request, #[SensitiveParameter] string $token): Response
    {
        $organization = $this->requireOrganization();
        $invitation = $this->invitations->resolve($token);
        $state = $this->state($organization, $invitation);

        return $this->render(
            '@Association/membership/invitation.html.twig',
            [
                'state' => $state,
                'organization' => $organization,
                'token' => $token,
                'returnPath' => $request->getPathInfo(),
                'notice' => $this->privacy->latest($organization),
            ],
            new Response(status: $state === self::STATE_INVALID ? Response::HTTP_NOT_FOUND : Response::HTTP_OK),
        );
    }

    #[Route('/accept', name: 'app_association_invitation_accept', methods: ['POST'])]
    #[OpenWhileRestricted]
    #[IsGranted('ROLE_USER')]
    public function accept(Request $request, #[SensitiveParameter] string $token): Response
    {
        if (!$this->isCsrfTokenValid('association_invitation_accept', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
        $organization = $this->requireOrganization();

        $invitation = $this->invitations->resolve($token);
        if ($invitation === null || $this->state($organization, $invitation) !== self::STATE_READY) {
            return $this->redirectToRoute('app_association_invitation', ['token' => $token]);
        }
        if (!$this->invitations->accept($invitation, $this->getAuthedUser())) {
            return $this->redirectToRoute('app_association_invitation', ['token' => $token]);
        }

        $this->addFlash('success', 'association_invitation.flash_accepted');

        return $this->redirectToRoute('app_association');
    }

    private function state(Organization $organization, ?Invitation $invitation): string
    {
        $user = $this->getUser();

        return match (true) {
            $invitation === null => self::STATE_INVALID,
            !$user instanceof User => self::STATE_GUEST,
            $this->register->linkedMember($organization, $user) !== null => self::STATE_LINKED,
            !$this->register->isLinkable($organization, $user) => self::STATE_OUTSIDE,
            default => self::STATE_READY,
        };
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
