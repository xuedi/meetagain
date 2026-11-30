<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Activity\ActivityService;
use App\Entity\User;
use App\Enum\UserStatus;
use App\Filter\Member\MemberFilterService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Activity\Messages\RegisterChanged;
use Plugin\Association\Entity\ExitReason;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Repository\MemberRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Translation\TranslatableMessage;

readonly class RegisterService
{
    public const int CANDIDATE_LIMIT = 20;

    public function __construct(
        private MemberRepository $members,
        private BylawsService $bylaws,
        private MemberFilterService $memberFilter,
        private ActivityService $activity,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {}

    public function today(): DateTimeImmutable
    {
        return $this->clock->now()->setTime(0, 0);
    }

    /**
     * @return list<Member>
     */
    public function current(Organization $organization): array
    {
        return $this->members->findCurrent($organization, $this->today());
    }

    /**
     * @return list<Member>
     */
    public function former(Organization $organization): array
    {
        return $this->members->findFormer($organization, $this->today());
    }

    public function find(Organization $organization, int $id): ?Member
    {
        return $this->members->findOneOfOrganization($organization, $id);
    }

    public function draft(Organization $organization): Member
    {
        return new Member($organization, $this->members->highestNumber($organization) + 1, $this->clock->now());
    }

    /**
     * @return list<Member>
     */
    public function payerChoices(Member $member): array
    {
        if ($this->payees($member) !== []) {
            return [];
        }

        return array_values(array_filter(
            $this->current($member->getOrganization()),
            static fn(Member $candidate): bool => $candidate !== $member && $candidate->getPayer() === null,
        ));
    }

    /**
     * @return list<Member>
     */
    public function payees(Member $member): array
    {
        return $member->getId() === null ? [] : $this->members->findPayees($member);
    }

    /**
     * @return list<TranslatableMessage>
     */
    public function violations(Member $member): array
    {
        $violations = [];
        $holder = $this->members->findOneByNumber($member->getOrganization(), $member->getMemberNumber());
        if ($holder !== null && $holder !== $member) {
            $violations[] = new TranslatableMessage('association_admin_register.violation_number_taken', ['%number%' => $member->getMemberNumber()]);
        }

        $payer = $member->getPayer();
        if ($payer === null) {
            return $violations;
        }
        if ($payer === $member) {
            $violations[] = new TranslatableMessage('association_admin_register.violation_payer_self');
        } elseif ($payer->getOrganization() !== $member->getOrganization()) {
            $violations[] = new TranslatableMessage('association_admin_register.violation_payer_elsewhere');
        } elseif ($payer->getPayer() !== null || $this->payees($member) !== []) {
            $violations[] = new TranslatableMessage('association_admin_register.violation_payer_chain');
        }

        return $violations;
    }

    public function save(Member $member, ?User $actor): void
    {
        $change = $member->getId() === null ? RegisterChanged::RECORDED : RegisterChanged::UPDATED;
        $this->entityManager->persist($member);
        $this->entityManager->flush();
        $this->log($member, $change, $actor);
    }

    public function exitDateFor(Member $member, DateTimeImmutable $noticeReceivedOn): DateTimeImmutable
    {
        return $this->bylaws->exitDate($member->getOrganization(), $noticeReceivedOn);
    }

    public function mayRecordNotice(Member $member): bool
    {
        return $member->getExitOn() === null;
    }

    public function mayWithdrawNotice(Member $member): bool
    {
        return $member->getExitReason() === ExitReason::Notice && !$member->isFormer($this->today());
    }

    public function mayRecordExit(Member $member): bool
    {
        return !$member->isFormer($this->today());
    }

    public function recordNotice(Member $member, DateTimeImmutable $noticeReceivedOn, ?User $actor): void
    {
        $member->recordNotice($noticeReceivedOn, $this->exitDateFor($member, $noticeReceivedOn));
        $this->entityManager->flush();
        $this->log($member, RegisterChanged::NOTICE_RECORDED, $actor);
    }

    public function withdrawNotice(Member $member, ?User $actor): void
    {
        $member->withdrawNotice();
        $this->entityManager->flush();
        $this->log($member, RegisterChanged::NOTICE_WITHDRAWN, $actor);
    }

    public function recordExit(Member $member, DateTimeImmutable $exitOn, ExitReason $reason, ?User $actor): void
    {
        $member->recordExit($exitOn, $reason);
        $this->entityManager->flush();
        $this->log($member, RegisterChanged::EXIT_RECORDED, $actor);
    }

    /**
     * @return list<User>
     */
    public function linkCandidates(Organization $organization, string $search): array
    {
        return $this->members->findLinkCandidates(
            $this->memberFilter->getUserIdFilter()->getUserIds(),
            $this->members->findLinkedUserIds($organization),
            $search,
            self::CANDIDATE_LIMIT,
        );
    }

    public function link(Member $member, int $userId, ?User $actor): bool
    {
        $user = $this->entityManager->find(User::class, $userId);
        $restrictTo = $this->memberFilter->getUserIdFilter()->getUserIds();
        $mayLink =
            $user instanceof User
            && $member->getUser() === null
            && $user->getStatus() === UserStatus::Active
            && ($restrictTo === null || in_array($userId, $restrictTo, true))
            && !in_array($userId, $this->members->findLinkedUserIds($member->getOrganization()), true);
        if (!$mayLink) {
            return false;
        }

        $member->setUser($user);
        $this->entityManager->flush();
        $this->log($member, RegisterChanged::ACCOUNT_LINKED, $actor);

        return true;
    }

    public function unlink(Member $member, ?User $actor): void
    {
        if ($member->getUser() === null) {
            return;
        }

        $member->setUser(null);
        $this->entityManager->flush();
        $this->log($member, RegisterChanged::ACCOUNT_UNLINKED, $actor);
    }

    private function log(Member $member, string $change, ?User $actor): void
    {
        $this->activity->log(RegisterChanged::TYPE, $actor, [
            'member_id' => $member->getId(),
            'member_number' => $member->getMemberNumber(),
            'change' => $change,
        ]);
    }
}
