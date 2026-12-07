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
use Plugin\Association\Privacy\Consent;
use Plugin\Association\Repository\CandidateRepository;
use Plugin\Association\Repository\ClaimRepository;
use Plugin\Association\Repository\DeliveryRepository;
use Plugin\Association\Repository\DemandRepository;
use Plugin\Association\Repository\ElectorRepository;
use Plugin\Association\Repository\InvitationRepository;
use Plugin\Association\Repository\MemberRepository;
use Plugin\Association\Repository\OrganizationRepository;
use Plugin\Association\Repository\PrivacyNoticeRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\String\UnicodeString;
use Symfony\Component\Translation\TranslatableMessage;

readonly class RegisterService
{
    public const int CANDIDATE_LIMIT = 20;
    public const int SUGGESTION_LIMIT = 5;
    public const string REASON_NUMBER = 'number';
    public const string REASON_NAME = 'name';
    public const string REASON_FIRST_NAME = 'first_name';
    public const string REASON_LAST_NAME = 'last_name';
    public const string REASON_EMAIL = 'email';

    private const int SUGGESTION_SCAN = 50;
    private const array REASON_WEIGHTS = [
        self::REASON_EMAIL => 3,
        self::REASON_NAME => 3,
        self::REASON_LAST_NAME => 2,
        self::REASON_FIRST_NAME => 1,
    ];

    public function __construct(
        private MemberRepository $members,
        private OrganizationRepository $organizations,
        private InvitationRepository $invitations,
        private ClaimRepository $claims,
        private PrivacyNoticeRepository $notices,
        private DeliveryRepository $deliveries,
        private ElectorRepository $voters,
        private CandidateRepository $candidates,
        private DemandRepository $demands,
        private BylawsService $bylaws,
        private MemberFilterService $memberFilter,
        private ActivityService $activity,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private ChargeService $ledger,
        private MandateService $mandates,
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
        $member = new Member($organization, $this->members->highestNumber($organization) + 1, $this->clock->now());
        if ($this->notices->findLatest($organization) !== null) {
            $member->setPrivacyNoticeGivenOn($this->today());
        }

        return $member;
    }

    public function noteNoticeGiven(Member $member): void
    {
        if ($member->getPrivacyNoticeGivenOn() === null && $this->notices->findLatest($member->getOrganization()) !== null) {
            $member->setPrivacyNoticeGivenOn($this->today());
        }
    }

    public function retentionYears(Organization $organization): ?int
    {
        return $organization->getFormerRetentionYears() ?? $this->bylaws->rulebook($organization)->formerRetentionYears();
    }

    public function retentionEndFor(Member $member): ?DateTimeImmutable
    {
        $exitOn = $member->getExitOn();
        $years = $this->retentionYears($member->getOrganization());
        if ($exitOn === null || $years === null) {
            return null;
        }

        return new DateTimeImmutable(sprintf('%d-12-31', (int) $exitOn->format('Y') + $years));
    }

    public function mayPseudonymise(Member $member): bool
    {
        if ($member->getId() === null || !$member->isFormer($this->today())) {
            return false;
        }

        return !$member->isPseudonymised() && $this->financeHold($member) === null;
    }

    /**
     * @return ?array{reason: string, until: ?DateTimeImmutable}
     */
    public function financeHold(Member $member): ?array
    {
        if ($member->getId() === null) {
            return null;
        }
        if ($this->ledger->outstandingOf($member) !== []) {
            return ['reason' => 'association_admin_register.hold_open_charges', 'until' => null];
        }
        $until = $this->mandates->retainedUntil($member);
        if ($until !== null && $until > $this->today()) {
            return ['reason' => 'association_admin_register.hold_mandate', 'until' => $until];
        }

        return null;
    }

    public function pseudonymise(Member $member, ?User $actor): bool
    {
        if (!$this->mayPseudonymise($member)) {
            return false;
        }

        $invitation = $this->invitations->findOneForMember($member);
        if ($invitation !== null) {
            $this->entityManager->remove($invitation);
        }
        $user = $member->getUser();
        $claim = $user === null ? null : $this->claims->findOneForUser($member->getOrganization(), $user);
        if ($claim !== null) {
            $this->entityManager->remove($claim);
        }
        $member->pseudonymise($this->today());
        $this->mandates->forgetAccounts($member);
        $this->entityManager->flush();
        $this->deliveries->forgetAddressesOf($member);
        $this->voters->forgetNamesOf($member);
        $this->candidates->forgetNamesOf($member);
        $this->demands->forgetNamesOf($member);
        $this->logChange($member, RegisterChanged::PSEUDONYMISED, $actor);

        return true;
    }

    public function pseudonymiseExpired(): int
    {
        $today = $this->today();
        $count = 0;
        foreach ($this->organizations->findAll() as $organization) {
            $years = $this->retentionYears($organization);
            if ($years === null) {
                continue;
            }
            $exitBefore = new DateTimeImmutable(sprintf('%d-01-01', (int) $today->format('Y') - $years));
            foreach ($this->members->findUnpseudonymisedExitedBefore($organization, $exitBefore) as $member) {
                if ($this->pseudonymise($member, null)) {
                    ++$count;
                }
            }
        }

        return $count;
    }

    /**
     * @return list<Member>
     */
    public function payerChoices(Member $member): array
    {
        if ($this->payees($member) !== []) {
            return [];
        }

        $choices = [];
        foreach ($this->current($member->getOrganization()) as $candidate) {
            if ($candidate !== $member && $candidate->getPayer() === null) {
                $choices[] = $candidate;
            }
        }

        return $choices;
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
        $this->logChange($member, $change, $actor);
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
        $this->logChange($member, RegisterChanged::NOTICE_RECORDED, $actor);
    }

    public function withdrawNotice(Member $member, ?User $actor): void
    {
        $member->withdrawNotice();
        $this->entityManager->flush();
        $this->logChange($member, RegisterChanged::NOTICE_WITHDRAWN, $actor);
    }

    public function recordExit(Member $member, DateTimeImmutable $exitOn, ExitReason $reason, ?User $actor): void
    {
        $member->recordExit($exitOn, $reason);
        $this->entityManager->flush();
        $this->logChange($member, RegisterChanged::EXIT_RECORDED, $actor);
    }

    public function consentOn(Member $member, Consent $consent): ?DateTimeImmutable
    {
        return match ($consent) {
            Consent::Listing => $member->getListingConsentOn(),
            Consent::Photos => $member->getPhotoConsentOn(),
            Consent::Publication => $member->getPublicationConsentOn(),
        };
    }

    public function setConsent(Member $member, Consent $consent, bool $given, ?User $actor): void
    {
        if (($this->consentOn($member, $consent) !== null) === $given) {
            return;
        }

        $date = $given ? $this->today() : null;
        match ($consent) {
            Consent::Listing => $member->setListingConsentOn($date),
            Consent::Photos => $member->setPhotoConsentOn($date),
            Consent::Publication => $member->setPublicationConsentOn($date),
        };
        $this->entityManager->flush();
        $this->logChange($member, $consent->change($given), $actor);
    }

    /**
     * @return array<string, bool>
     */
    public function consentStates(Member $member): array
    {
        $states = [];
        foreach (Consent::cases() as $consent) {
            $states[$consent->value] = $this->consentOn($member, $consent) !== null;
        }

        return $states;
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

    /**
     * @return list<array{user: User, reasons: list<string>}>
     */
    public function accountSuggestions(Member $member): array
    {
        if ($member->getId() === null || $member->getUser() !== null || $member->isFormer($this->today())) {
            return [];
        }

        $names = [];
        foreach ([$member->getFirstName(), $member->getLastName()] as $name) {
            if (trim($name) !== '') {
                $names[] = trim($name);
            }
        }
        $email = $this->matchKey((string) $member->getEmail());
        if ($email === '' && $names === []) {
            return [];
        }

        $suggested = [];
        $accounts = $this->members->findSuggestedAccounts(
            $this->memberFilter->getUserIdFilter()->getUserIds(),
            $this->members->findLinkedUserIds($member->getOrganization()),
            $email,
            $names,
            self::SUGGESTION_SCAN,
        );
        foreach ($accounts as $user) {
            $reasons = $this->accountReasons($member, $user, $email);
            if ($reasons !== []) {
                $suggested[] = ['user' => $user, 'reasons' => $reasons];
            }
        }

        usort(
            $suggested,
            fn(array $a, array $b): int => (
                [$this->weight($b['reasons']), (string) $a['user']->getName()] <=> [
                    $this->weight($a['reasons']),
                    (string) $b['user']->getName(),
                ]
            ),
        );

        return array_slice($suggested, 0, self::SUGGESTION_LIMIT);
    }

    public function matchKey(string $value): string
    {
        return new UnicodeString($value)->ascii()->lower()->collapseWhitespace()->trim()->toString();
    }

    public function link(Member $member, int $userId, ?User $actor, string $change = RegisterChanged::ACCOUNT_LINKED): bool
    {
        $user = $this->entityManager->find(User::class, $userId);
        if (!$user instanceof User || $member->getUser() !== null || $member->isPseudonymised() || !$this->isLinkable($member->getOrganization(), $user)) {
            return false;
        }

        $member->setUser($user);
        $this->entityManager->flush();
        $this->logChange($member, $change, $actor);

        return true;
    }

    public function isLinkable(Organization $organization, User $user): bool
    {
        if ($user->getStatus() !== UserStatus::Active || !$this->isInsideMemberFilter($user)) {
            return false;
        }

        $linkedUserIds = $this->members->findLinkedUserIds($organization);

        return !in_array($user->getId(), $linkedUserIds, true);
    }

    public function isInsideMemberFilter(User $user): bool
    {
        $restrictTo = $this->memberFilter->getUserIdFilter()->getUserIds();

        return $restrictTo === null || in_array($user->getId(), $restrictTo, true);
    }

    public function linkedMember(Organization $organization, User $user): ?Member
    {
        return $this->members->findOneForUser($organization, $user);
    }

    public function unlink(Member $member, ?User $actor): void
    {
        if ($member->getUser() === null) {
            return;
        }

        $member->setUser(null);
        $this->entityManager->flush();
        $this->logChange($member, RegisterChanged::ACCOUNT_UNLINKED, $actor);
    }

    /**
     * @return list<string>
     */
    private function accountReasons(Member $member, User $user, string $email): array
    {
        $accountName = ' ' . $this->matchKey((string) $user->getName()) . ' ';
        $firstName = $this->matchKey($member->getFirstName());
        $lastName = $this->matchKey($member->getLastName());
        $hasFirstName = $firstName !== '' && str_contains($accountName, ' ' . $firstName . ' ');
        $hasLastName = $lastName !== '' && str_contains($accountName, ' ' . $lastName . ' ');

        $reasons = [];
        if ($hasFirstName && $hasLastName) {
            $reasons[] = self::REASON_NAME;
        } elseif ($hasLastName) {
            $reasons[] = self::REASON_LAST_NAME;
        } elseif ($hasFirstName) {
            $reasons[] = self::REASON_FIRST_NAME;
        }
        if ($email !== '' && $email === $this->matchKey((string) $user->getEmail())) {
            $reasons[] = self::REASON_EMAIL;
        }

        return $reasons;
    }

    /**
     * @param list<string> $reasons
     */
    private function weight(array $reasons): int
    {
        $weight = 0;
        foreach ($reasons as $reason) {
            $weight += self::REASON_WEIGHTS[$reason] ?? 0;
        }

        return $weight;
    }

    public function logChange(Member $member, string $change, ?User $actor): void
    {
        $this->logChangeFor((int) $member->getId(), $member->getMemberNumber(), $change, $actor);
    }

    public function logChangeFor(int $memberId, int $memberNumber, string $change, ?User $actor): void
    {
        $this->activity->log(RegisterChanged::TYPE, $actor, [
            'member_id' => $memberId,
            'member_number' => $memberNumber,
            'change' => $change,
        ]);
    }
}
