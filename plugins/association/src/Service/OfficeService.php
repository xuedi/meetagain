<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Activity\ActivityService;
use App\Entity\User;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Activity\Messages\OfficesChanged;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Office;
use Plugin\Association\Entity\OfficeAccess;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\Term;
use Plugin\Association\Entity\TermEndReason;
use Plugin\Association\Entity\TermState;
use Plugin\Association\Jurisdiction\Representation;
use Plugin\Association\Repository\MemberRepository;
use Plugin\Association\Repository\OfficeRepository;
use Plugin\Association\Repository\TermRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Translation\TranslatableMessage;

readonly class OfficeService
{
    private const string OPEN_END = '9999-12-31';

    public function __construct(
        private OfficeRepository $offices,
        private TermRepository $terms,
        private MemberRepository $members,
        private BylawsService $bylaws,
        private ActivityService $activity,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {}

    public function today(): DateTimeImmutable
    {
        return $this->clock->now()->setTime(0, 0);
    }

    /**
     * @return list<Office>
     */
    public function all(Organization $organization): array
    {
        return $this->offices->findForOrganization($organization);
    }

    public function find(Organization $organization, int $id): ?Office
    {
        return $this->offices->findOneOfOrganization($organization, $id);
    }

    public function draft(Organization $organization): Office
    {
        $office = new Office($organization, $this->clock->now());
        $office->setPosition($this->offices->highestPosition($organization) + 1);

        return $office;
    }

    /**
     * @return array<int, int>
     */
    public function termCounts(Organization $organization): array
    {
        return $this->terms->countByOffice($organization);
    }

    /**
     * @return list<TranslatableMessage>
     */
    public function officeViolations(Office $office): array
    {
        if ($office->isAudits() && $office->getFinanceAccess() === OfficeAccess::Manage) {
            return [new TranslatableMessage('association_admin_offices.violation_audits_manage')];
        }
        if ($office->getId() === null) {
            return [];
        }

        $holders = count($this->holders($office));
        $violations = [];
        if ($office->isArchived() && $holders > 0) {
            $violations[] = new TranslatableMessage('association_admin_offices.violation_archive_in_office');
        }
        if ($office->getSeats() < $holders) {
            $violations[] = new TranslatableMessage('association_admin_offices.violation_seats_below_holders', ['%count%' => $holders]);
        }

        return $violations;
    }

    public function saveOffice(Office $office, ?User $actor): void
    {
        $change = $office->getId() === null ? OfficesChanged::OFFICE_CREATED : OfficesChanged::OFFICE_UPDATED;
        $this->entityManager->persist($office);
        $this->entityManager->flush();
        $this->log($office, $change, null, $actor);
    }

    public function deleteOffice(Office $office, ?User $actor): bool
    {
        if (($this->termCounts($office->getOrganization())[(int) $office->getId()] ?? 0) > 0) {
            return false;
        }

        $this->log($office, OfficesChanged::OFFICE_DELETED, null, $actor);
        $this->entityManager->remove($office);
        $this->entityManager->flush();

        return true;
    }

    /**
     * @return list<Term>
     */
    public function terms(Office $office): array
    {
        return $this->terms->findForOffice($office);
    }

    /**
     * @return list<Term>
     */
    public function termsOf(Member $member): array
    {
        return $member->getId() === null ? [] : $this->terms->findForMember($member);
    }

    public function findTerm(Organization $organization, int $id): ?Term
    {
        return $this->terms->findOneOfOrganization($organization, $id);
    }

    public function state(Term $term, ?DateTimeImmutable $day = null): TermState
    {
        $day = ($day ?? $this->today())->format('Y-m-d');
        if ($term->getStartsOn()->format('Y-m-d') > $day) {
            return TermState::Upcoming;
        }
        if ($this->lastDay($term) < $day) {
            return TermState::Ended;
        }
        $plannedEnd = $term->getPlannedEndOn()?->format('Y-m-d');

        return $plannedEnd !== null && $plannedEnd < $day ? TermState::HeldOver : TermState::Current;
    }

    public function lastDayOf(Term $term): ?DateTimeImmutable
    {
        $lastDay = $this->lastDay($term);
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $lastDay);

        return $lastDay === self::OPEN_END || $date === false ? null : $date;
    }

    /**
     * @return list<Term>
     */
    public function currentHolders(Organization $organization): array
    {
        $holders = [];
        foreach ($this->terms->findForOrganization($organization) as $term) {
            if (!$term->getOffice()->isArchived() && $this->state($term)->isInOffice()) {
                $holders[] = $term;
            }
        }
        usort(
            $holders,
            static fn(Term $a, Term $b): int => [$a->getOffice()->getPosition(), $a->getStartsOn()] <=> [$b->getOffice()->getPosition(), $b->getStartsOn()],
        );

        return $holders;
    }

    /**
     * @return list<Member>
     */
    public function auditorsOn(Organization $organization, DateTimeImmutable $day): array
    {
        $members = [];
        foreach ($this->terms->findForOrganization($organization) as $term) {
            if ($term->getOffice()->isAudits() && !$term->getOffice()->isArchived() && $this->state($term, $day)->isInOffice()) {
                $members[(int) $term->getMember()->getId()] = $term->getMember();
            }
        }

        return array_values($members);
    }

    public function auditsFor(Organization $organization, User $user): bool
    {
        foreach ($this->terms->findOpenForUser($organization, $user, $this->today()) as $term) {
            if ($term->getOffice()->isAudits() && $this->state($term)->isInOffice()) {
                return true;
            }
        }

        return false;
    }

    public function boardMembersOn(Organization $organization, DateTimeImmutable $day): array
    {
        $members = [];
        foreach ($this->terms->findForOrganization($organization) as $term) {
            if ($term->getOffice()->isBoard() && $this->state($term, $day)->isInOffice()) {
                $members[(int) $term->getMember()->getId()] = $term->getMember();
            }
        }

        return array_values($members);
    }

    /**
     * @return list<Term>
     */
    public function holders(Office $office): array
    {
        $holders = [];
        foreach ($office->getId() === null ? [] : $this->terms($office) as $term) {
            if ($this->state($term)->isInOffice()) {
                $holders[] = $term;
            }
        }

        return array_reverse($holders);
    }

    /**
     * @return array<int, list<Term>>
     */
    public function holdersByOffice(Organization $organization): array
    {
        $holders = [];
        foreach ($this->terms->findForOrganization($organization) as $term) {
            if ($this->state($term)->isInOffice()) {
                $holders[(int) $term->getOffice()->getId()][] = $term;
            }
        }

        return $holders;
    }

    public function draftTerm(Office $office, Member $member, DateTimeImmutable $startsOn): Term
    {
        return new Term($office, $member, $startsOn, $this->clock->now());
    }

    public function plannedEndFor(Office $office, DateTimeImmutable $startsOn): ?DateTimeImmutable
    {
        $years = $office->getTermYears();

        return $years === null ? null : $startsOn->modify(sprintf('+%d years', $years));
    }

    /**
     * @return list<Member>
     */
    public function holderChoices(Organization $organization): array
    {
        return $this->members->findCurrent($organization, $this->today());
    }

    /**
     * @return list<Term>
     */
    public function successionChoices(Office $office): array
    {
        $choices = [];
        foreach ($this->holders($office) as $term) {
            if ($term->getEndedOn() === null) {
                $choices[] = $term;
            }
        }

        return $choices;
    }

    public function preselectedSuccession(Office $office): ?Term
    {
        $holders = $this->holders($office);
        if (count($holders) < $office->getSeats()) {
            return null;
        }

        foreach ($holders as $term) {
            if ($term->getEndedOn() === null && $this->state($term) === TermState::HeldOver) {
                return $term;
            }
        }

        return null;
    }

    /**
     * @return list<TranslatableMessage>
     */
    public function appointViolations(Term $term, ?Term $succeeds): array
    {
        $office = $term->getOffice();
        $member = $term->getMember();
        $start = $term->getStartsOn()->format('Y-m-d');
        $exitOn = $member->getExitOn()?->format('Y-m-d');
        $plannedEnd = $term->getPlannedEndOn()?->format('Y-m-d');

        $violations = [];
        if ($office->isArchived()) {
            $violations[] = new TranslatableMessage('association_admin_offices.violation_office_archived');
        }
        if ($member->getJoinedOn()->format('Y-m-d') > $start || $exitOn !== null && $exitOn < $start) {
            $violations[] = new TranslatableMessage('association_admin_offices.violation_holder_not_member');
        }
        if ($plannedEnd !== null && $plannedEnd < $start) {
            $violations[] = new TranslatableMessage('association_admin_offices.violation_planned_end_before_start');
        }
        $succeedsOtherOffice = $succeeds !== null && $succeeds->getOffice() !== $office;
        if ($succeedsOtherOffice || $succeeds !== null && $succeeds->getStartsOn()->format('Y-m-d') >= $start) {
            $violations[] = new TranslatableMessage('association_admin_offices.violation_succeeds');

            return $violations;
        }

        $new = [$start, $this->lastDay($term)];
        $others = $this->otherIntervals($term, $succeeds);
        foreach ($others as [$other, $interval]) {
            if ($other->getMember() === $member && $this->overlaps($new, $interval)) {
                $violations[] = new TranslatableMessage('association_admin_offices.violation_holds_already');
                break;
            }
        }
        if ($this->mostAtOnce($new, array_column($others, 1)) > $office->getSeats()) {
            $violations[] = new TranslatableMessage('association_admin_offices.violation_seats', ['%seats%' => $office->getSeats()]);
        }

        return $violations;
    }

    public function appoint(Term $term, ?Term $succeeds, ?User $actor): void
    {
        $succeeds?->end($term->getStartsOn()->modify('-1 day'), TermEndReason::Succeeded);
        $this->entityManager->persist($term);
        $this->entityManager->flush();
        if ($succeeds !== null) {
            $this->log($succeeds->getOffice(), OfficesChanged::TERM_ENDED, $succeeds->getMember(), $actor);
        }
        $this->log($term->getOffice(), OfficesChanged::TERM_APPOINTED, $term->getMember(), $actor);
    }

    public function mayEnd(Term $term): bool
    {
        return $term->getEndedOn() === null && $this->state($term) !== TermState::Ended;
    }

    /**
     * @return list<TranslatableMessage>
     */
    public function endViolations(Term $term, DateTimeImmutable $endedOn): array
    {
        if ($endedOn->format('Y-m-d') < $term->getStartsOn()->format('Y-m-d')) {
            return [new TranslatableMessage('association_admin_offices.violation_end_before_start')];
        }

        return [];
    }

    public function endTerm(Term $term, DateTimeImmutable $endedOn, TermEndReason $reason, ?User $actor): void
    {
        $term->end($endedOn, $reason);
        $this->entityManager->flush();
        $this->log($term->getOffice(), OfficesChanged::TERM_ENDED, $term->getMember(), $actor);
    }

    public function deleteTerm(Term $term, ?User $actor): void
    {
        $this->log($term->getOffice(), OfficesChanged::TERM_DELETED, $term->getMember(), $actor);
        $this->entityManager->remove($term);
        $this->entityManager->flush();
    }

    public function representation(Organization $organization): ?TranslatableMessage
    {
        $count = $this->boardMemberCount($organization);
        if ($count === 0) {
            return null;
        }
        if ($count === 1) {
            return new TranslatableMessage('association_admin_offices.representation_single');
        }

        $parameters = $this->bylaws->parametersInForceOn($organization, $this->today());

        return match ($parameters->representation) {
            Representation::Individual => new TranslatableMessage('association_admin_offices.representation_individual', ['%count%' => $count]),
            Representation::Majority => new TranslatableMessage('association_admin_offices.representation_majority', [
                '%count%' => $count,
                '%needed%' => intdiv($count, 2) + 1,
            ]),
            Representation::Joint => new TranslatableMessage('association_admin_offices.representation_joint', [
                '%count%' => $count,
                '%needed%' => $parameters->jointSignatories,
            ]),
        };
    }

    /**
     * @return list<TranslatableMessage>
     */
    public function warnings(Organization $organization): array
    {
        $boardOffices = 0;
        foreach ($this->all($organization) as $office) {
            if ($office->isBoard() && !$office->isArchived()) {
                ++$boardOffices;
            }
        }
        if ($boardOffices === 0) {
            return [new TranslatableMessage('association_admin_offices.warning_no_board_office')];
        }

        $count = $this->boardMemberCount($organization);
        if ($count === 0) {
            return [new TranslatableMessage('association_admin_offices.warning_no_board_holder')];
        }

        $parameters = $this->bylaws->parametersInForceOn($organization, $this->today());
        if ($parameters->representation === Representation::Joint && $parameters->jointSignatories > $count) {
            return [new TranslatableMessage('association_admin_offices.warning_joint_exceeds', [
                '%needed%' => $parameters->jointSignatories,
                '%count%' => $count,
            ])];
        }

        return [];
    }

    public function accessOf(Organization $organization, User $user): ?OfficeAccess
    {
        $access = null;
        foreach ($this->terms->findOpenForUser($organization, $user, $this->today()) as $term) {
            if (!$this->state($term)->isInOffice()) {
                continue;
            }
            $granted = $term->getOffice()->getAccess();
            if ($granted === OfficeAccess::Manage) {
                return $granted;
            }
            if ($access === null || $granted === OfficeAccess::Read) {
                $access = $granted;
            }
        }

        return $access;
    }

    public function financeAccessOf(Organization $organization, User $user): ?OfficeAccess
    {
        $access = null;
        foreach ($this->terms->findOpenForUser($organization, $user, $this->today()) as $term) {
            if (!$this->state($term)->isInOffice()) {
                continue;
            }
            $granted = $term->getOffice()->getFinanceAccess();
            if ($granted === OfficeAccess::Manage) {
                return $granted;
            }
            if ($granted === OfficeAccess::Read) {
                $access = $granted;
            }
        }

        return $access;
    }

    public function hasLinkedManager(Organization $organization): bool
    {
        foreach ($this->terms->findOpenWithAccount($organization, OfficeAccess::Manage, $this->today()) as $term) {
            if ($this->state($term)->isInOffice()) {
                return true;
            }
        }

        return false;
    }

    private function boardMemberCount(Organization $organization): int
    {
        $members = [];
        foreach ($this->holdersByOffice($organization) as $terms) {
            foreach ($terms as $term) {
                if ($term->getOffice()->isBoard() && !$term->getOffice()->isArchived()) {
                    $members[spl_object_id($term->getMember())] = true;
                }
            }
        }

        return count($members);
    }

    private function lastDay(Term $term): string
    {
        $ends = [self::OPEN_END];
        $endedOn = $term->getEndedOn();
        if ($endedOn !== null) {
            $ends[] = $endedOn->format('Y-m-d');
        }
        $exitOn = $term->getMember()->getExitOn();
        if ($exitOn !== null) {
            $ends[] = $exitOn->format('Y-m-d');
        }
        $plannedEnd = $term->getPlannedEndOn();
        if ($plannedEnd !== null && !$this->holdsOver($term->getOffice()->getOrganization(), $plannedEnd)) {
            $ends[] = $plannedEnd->format('Y-m-d');
        }

        return min($ends);
    }

    private function holdsOver(Organization $organization, DateTimeImmutable $plannedEnd): bool
    {
        return $this->bylaws->parametersInForceOn($organization, $plannedEnd)->termHoldover;
    }

    /**
     * @return list<array{0: Term, 1: array{0: string, 1: string}}>
     */
    private function otherIntervals(Term $term, ?Term $succeeds): array
    {
        $dayBefore = $term->getStartsOn()->modify('-1 day')->format('Y-m-d');
        $intervals = [];
        foreach ($this->terms($term->getOffice()) as $other) {
            if ($other === $term) {
                continue;
            }
            $lastDay = $this->lastDay($other);
            if ($other === $succeeds) {
                $lastDay = min($lastDay, $dayBefore);
            }
            $intervals[] = [$other, [$other->getStartsOn()->format('Y-m-d'), $lastDay]];
        }

        return $intervals;
    }

    /**
     * @param array{0: string, 1: string} $a
     * @param array{0: string, 1: string} $b
     */
    private function overlaps(array $a, array $b): bool
    {
        return $a[0] <= $b[1] && $b[0] <= $a[1];
    }

    /**
     * @param array{0: string, 1: string} $new
     * @param list<array{0: string, 1: string}> $others
     */
    private function mostAtOnce(array $new, array $others): int
    {
        $days = [$new[0]];
        foreach ($others as [$start]) {
            if ($start >= $new[0] && $start <= $new[1]) {
                $days[] = $start;
            }
        }

        $most = 0;
        foreach ($days as $day) {
            $count = 1;
            foreach ($others as $interval) {
                if ($interval[0] <= $day && $day <= $interval[1]) {
                    ++$count;
                }
            }
            $most = max($most, $count);
        }

        return $most;
    }

    private function log(Office $office, string $change, ?Member $member, ?User $actor): void
    {
        $this->activity->log(OfficesChanged::TYPE, $actor, [
            'office_id' => $office->getId(),
            'office' => $office->getName(),
            'member_number' => $member?->getMemberNumber(),
            'change' => $change,
        ]);
    }
}
