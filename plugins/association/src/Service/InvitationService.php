<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Activity\Messages\RegisterChanged;
use Plugin\Association\Emails\Invitation as InvitationMail;
use Plugin\Association\Entity\Invitation;
use Plugin\Association\Entity\Member;
use Plugin\Association\Repository\ClaimRepository;
use Plugin\Association\Repository\InvitationRepository;
use SensitiveParameter;
use Symfony\Component\Clock\ClockInterface;

readonly class InvitationService
{
    public const string TOKEN_PATTERN = '[a-f0-9]{64}';
    private const int TOKEN_BYTES = 32;

    public function __construct(
        private InvitationRepository $invitations,
        private ClaimRepository $claims,
        private RegisterService $register,
        private OrganizationService $organizations,
        private InvitationMail $mail,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {}

    public function mayInvite(Member $member): bool
    {
        return (
            $member->getId() !== null
            && $member->getUser() === null
            && trim((string) $member->getEmail()) !== ''
            && !$member->isFormer($this->register->today())
        );
    }

    public function openFor(Member $member): ?Invitation
    {
        $invitation = $this->invitations->findOneForMember($member);

        return $invitation === null || $invitation->getExpiresAt() <= $this->clock->now() ? null : $invitation;
    }

    public function send(Member $member, ?User $actor, string $locale): bool
    {
        if (!$this->mayInvite($member)) {
            return false;
        }

        $token = bin2hex(random_bytes(self::TOKEN_BYTES));
        $now = $this->clock->now();
        $invitation = $this->invitations->findOneForMember($member);
        if ($invitation === null) {
            $invitation = new Invitation($member, $this->hash($token), $actor, $now);
            $this->entityManager->persist($invitation);
        } else {
            $invitation->renew($this->hash($token), $actor, $now);
        }
        $this->entityManager->flush();

        $this->mail->send([
            'member' => $member,
            'token' => $token,
            'locale' => $locale,
            'expiresAt' => $invitation->getExpiresAt(),
        ]);
        $this->register->logChange($member, RegisterChanged::INVITATION_SENT, $actor);

        return true;
    }

    public function resolve(#[SensitiveParameter] string $token): ?Invitation
    {
        if (preg_match('/^' . self::TOKEN_PATTERN . '$/', $token) !== 1) {
            return null;
        }

        $invitation = $this->invitations->findOneByTokenHash($this->hash($token));
        $organization = $this->organizations->current();
        if ($invitation === null || $organization === null) {
            return null;
        }

        $member = $invitation->getMember();
        $isExpired = $invitation->getExpiresAt() <= $this->clock->now();
        $isElsewhere = $member->getOrganization()->getId() !== $organization->getId();
        if ($isExpired || $isElsewhere || $member->getUser() !== null || $member->isFormer($this->register->today())) {
            return null;
        }

        return $invitation;
    }

    public function accept(Invitation $invitation, User $user): bool
    {
        $member = $invitation->getMember();
        if (!$this->register->link($member, (int) $user->getId(), $user, RegisterChanged::INVITATION_ACCEPTED)) {
            return false;
        }

        $this->register->noteNoticeGiven($member);
        $this->entityManager->remove($invitation);
        $claim = $this->claims->findOneForUser($member->getOrganization(), $user);
        if ($claim !== null) {
            $this->entityManager->remove($claim);
        }
        $this->entityManager->flush();

        return true;
    }

    private function hash(#[SensitiveParameter] string $token): string
    {
        return hash('sha256', $token);
    }
}
