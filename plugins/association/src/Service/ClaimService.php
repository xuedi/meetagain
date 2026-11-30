<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Entity\Claim;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Repository\ClaimRepository;
use Plugin\Association\Repository\MemberRepository;
use Symfony\Component\Clock\ClockInterface;

readonly class ClaimService
{
    public function __construct(
        private ClaimRepository $claims,
        private MemberRepository $members,
        private RegisterService $register,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {}

    public function mayClaim(Organization $organization, User $user): bool
    {
        return $this->register->isLinkable($organization, $user);
    }

    public function ownClaim(Organization $organization, User $user): ?Claim
    {
        $claim = $this->claims->findOneForUser($organization, $user);

        return $claim === null || $this->isExpired($claim) ? null : $claim;
    }

    public function submit(Organization $organization, User $user, string $firstName, string $lastName, ?int $memberNumber, ?string $note): void
    {
        if (!$this->mayClaim($organization, $user)) {
            return;
        }

        $existing = $this->claims->findOneForUser($organization, $user);
        if ($existing !== null) {
            if (!$this->isExpired($existing)) {
                return;
            }
            $this->entityManager->remove($existing);
            $this->entityManager->flush();
        }

        $note = trim((string) $note);
        $this->entityManager->persist(
            new Claim(
                $organization,
                $user,
                trim($firstName),
                trim($lastName),
                $memberNumber,
                $note === '' ? null : mb_substr($note, 0, Claim::NOTE_MAX_LENGTH),
                $this->clock->now(),
            ),
        );
        $this->entityManager->flush();
    }

    public function withdraw(Claim $claim): void
    {
        if (!$claim->isOpen()) {
            return;
        }

        $this->entityManager->remove($claim);
        $this->entityManager->flush();
    }

    /**
     * @return list<Claim>
     */
    public function pending(Organization $organization): array
    {
        return $this->claims->findUnexpired($organization, $this->clock->now());
    }

    public function countOpen(Organization $organization): int
    {
        $open = 0;
        foreach ($this->pending($organization) as $claim) {
            if ($claim->isOpen()) {
                $open++;
            }
        }

        return $open;
    }

    /**
     * @return list<Claim>
     */
    public function openInScope(?string $scopeId): array
    {
        return $this->claims->findOpenForScope($scopeId, $this->clock->now());
    }

    public function find(Organization $organization, int $id): ?Claim
    {
        return $this->claims->findOneUnexpired($organization, $id, $this->clock->now());
    }

    /**
     * @return list<array{member: Member, reasons: list<string>}>
     */
    public function candidates(Claim $claim): array
    {
        $ranked = [];
        foreach ($this->members->findUnlinkedCurrent($claim->getOrganization(), $this->register->today()) as $member) {
            $reasons = $this->reasons($claim, $member);
            if ($reasons !== []) {
                $ranked[] = ['member' => $member, 'reasons' => $reasons];
            }
        }

        usort(
            $ranked,
            static fn(array $a, array $b): int => (
                [count($b['reasons']), $a['member']->getMemberNumber()] <=> [
                    count($a['reasons']),
                    $b['member']->getMemberNumber(),
                ]
            ),
        );

        return $ranked;
    }

    /**
     * @return list<Member>
     */
    public function search(Organization $organization, string $search): array
    {
        $needle = $this->register->matchKey($search);
        if ($needle === '') {
            return [];
        }

        $found = [];
        foreach ($this->members->findUnlinkedCurrent($organization, $this->register->today()) as $member) {
            $numberMatches = (string) $member->getMemberNumber() === $needle;
            if ($numberMatches || str_contains($this->register->matchKey($member->getDisplayName()), $needle)) {
                $found[] = $member;
            }
            if (count($found) >= RegisterService::CANDIDATE_LIMIT) {
                break;
            }
        }

        return $found;
    }

    public function approve(Claim $claim, int $memberId, ?User $actor): bool
    {
        if (!$claim->isOpen()) {
            return false;
        }

        $member = $this->members->findOneOfOrganization($claim->getOrganization(), $memberId);
        if ($member === null || $member->isFormer($this->register->today())) {
            return false;
        }
        if (!$this->register->link($member, (int) $claim->getUser()->getId(), $actor)) {
            return false;
        }

        $this->register->noteNoticeGiven($member);
        $this->entityManager->remove($claim);
        $this->entityManager->flush();

        return true;
    }

    public function decline(Claim $claim): void
    {
        if (!$claim->isOpen()) {
            return;
        }

        $claim->decline($this->clock->now());
        $this->entityManager->flush();
    }

    public function deleteForUser(User $user): void
    {
        $this->claims->deleteForUser($user);
    }

    /**
     * @return list<Claim>
     */
    public function ofUser(User $user): array
    {
        return $this->claims->findForUser($user);
    }

    /**
     * @return list<string>
     */
    private function reasons(Claim $claim, Member $member): array
    {
        $reasons = [];
        if ($claim->getMemberNumber() !== null && $claim->getMemberNumber() === $member->getMemberNumber()) {
            $reasons[] = RegisterService::REASON_NUMBER;
        }

        $lastNameMatches = $this->register->matchKey($claim->getLastName()) === $this->register->matchKey($member->getLastName());
        if ($lastNameMatches && $this->register->matchKey($claim->getFirstName()) === $this->register->matchKey($member->getFirstName())) {
            $reasons[] = RegisterService::REASON_NAME;
        } elseif ($lastNameMatches) {
            $reasons[] = RegisterService::REASON_LAST_NAME;
        }

        $memberEmail = $this->register->matchKey((string) $member->getEmail());
        if ($memberEmail !== '' && $memberEmail === $this->register->matchKey((string) $claim->getUser()->getEmail())) {
            $reasons[] = RegisterService::REASON_EMAIL;
        }

        return $reasons;
    }

    private function isExpired(Claim $claim): bool
    {
        return $claim->getExpiresAt() <= $this->clock->now();
    }
}
