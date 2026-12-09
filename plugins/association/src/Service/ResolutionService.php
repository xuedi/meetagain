<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Entity\User;
use App\Service\Security\ContentSanitizer;
use DateTimeImmutable;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Activity\Messages\ResolutionChanged;
use Plugin\Association\Entity\AgendaItem;
use Plugin\Association\Entity\Assembly;
use Plugin\Association\Entity\Assent;
use Plugin\Association\Entity\Body;
use Plugin\Association\Entity\Candidate;
use Plugin\Association\Entity\Cast;
use Plugin\Association\Entity\Choice;
use Plugin\Association\Entity\Elector;
use Plugin\Association\Entity\Exclusion;
use Plugin\Association\Entity\Meeting;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Motion;
use Plugin\Association\Entity\Office;
use Plugin\Association\Entity\Presence;
use Plugin\Association\Entity\Resolution;
use Plugin\Association\Entity\ResolutionKind;
use Plugin\Association\Entity\ResolutionOutcome;
use Plugin\Association\Entity\Term;
use Plugin\Association\Jurisdiction\Majority;
use Plugin\Association\Jurisdiction\RulebookInterface;
use Plugin\Association\Jurisdiction\Tally;
use Plugin\Association\Repository\CastRepository;
use Plugin\Association\Repository\ResolutionRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Translation\TranslatableMessage;

readonly class ResolutionService
{
    public const int TEXT_MAX = 10000;

    public function __construct(
        private MeetingService $meetings,
        private BylawsService $bylaws,
        private OfficeService $offices,
        private CastRepository $casts,
        private ResolutionRepository $resolutions,
        private ContentSanitizer $sanitizer,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {}

    /**
     * @return list<ResolutionKind>
     */
    public function kindsFor(Assembly $assembly): array
    {
        if ($assembly->isCircular()) {
            return $this->circularKinds($assembly->getBody());
        }

        return $assembly->isBoard() ? [ResolutionKind::Ordinary, ResolutionKind::Procedural] : ResolutionKind::cases();
    }

    /**
     * @return list<ResolutionKind>
     */
    public function circularKinds(Body $body): array
    {
        if ($body === Body::Board) {
            return [ResolutionKind::Ordinary];
        }

        return array_values(array_filter(ResolutionKind::cases(), static fn(ResolutionKind $kind): bool => $kind !== ResolutionKind::Election));
    }

    public function find(Meeting $meeting, int $id): ?Resolution
    {
        foreach ($meeting->getResolutions() as $resolution) {
            if ($resolution->getId() === $id) {
                return $resolution;
            }
        }

        return null;
    }

    public function voting(Meeting $meeting): ?Resolution
    {
        foreach ($meeting->getResolutions() as $resolution) {
            if ($resolution->isVoting()) {
                return $resolution;
            }
        }

        return null;
    }

    public function candidate(Resolution $resolution, int $id): ?Candidate
    {
        foreach ($resolution->getCandidates() as $candidate) {
            if ($candidate->getId() === $id) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * @param list<Motion> $motions
     * @return array<int, Resolution> motion id => resolution
     */
    public function decidedForMotions(array $motions): array
    {
        return $this->resolutions->findDecidedForMotions($motions);
    }

    public function castOf(Resolution $resolution, Elector $voter): ?Cast
    {
        return $resolution->getId() === null || $voter->getId() === null ? null : $this->casts->findOneFor($resolution, $voter);
    }

    /**
     * @param list<Member> $candidates
     */
    public function prepare(
        Meeting $meeting,
        AgendaItem $item,
        ResolutionKind $kind,
        string $wording,
        ?Office $office,
        array $candidates,
        User $actor,
    ): Resolution|TranslatableMessage {
        $assembly = $meeting->getAssembly();
        if ($meeting->isClosed() || $item->getAssembly() !== $assembly) {
            return new TranslatableMessage('association_admin_meeting.refusal_closed');
        }
        if ($assembly->isCircular()) {
            return new TranslatableMessage('association_admin_meeting.refusal_circular');
        }
        if (!in_array($kind, $this->kindsFor($assembly), true)) {
            return new TranslatableMessage('association_admin_meeting.refusal_kind_body');
        }

        $motion = $item->getMotion();
        if ($kind !== ResolutionKind::Procedural && $motion !== null && $motion->isAdmitted()) {
            $kind = ResolutionKind::fromMotion($motion->getKind());
            $wording = $motion->getWording();
        }
        $wording = mb_substr(trim($this->sanitizer->toPlainText($wording)), 0, self::TEXT_MAX);
        if ($wording === '' && $kind === ResolutionKind::Election) {
            $wording = $item->getTitle();
        }
        if ($wording === '') {
            return new TranslatableMessage('association_admin_meeting.refusal_wording');
        }
        if ($kind->isFundamental() && $item->isSupplement()) {
            return new TranslatableMessage('association_admin_meeting.refusal_fundamental_supplement');
        }
        $organization = $assembly->getOrganization();
        $foreign = array_filter($candidates, static fn(Member $member): bool => $member->getOrganization() !== $organization);
        $electionInvalid = $candidates === [] || $foreign !== [] || $office !== null && $office->getOrganization() !== $organization;
        if ($kind === ResolutionKind::Election && $electionInvalid) {
            return new TranslatableMessage('association_admin_meeting.refusal_candidates');
        }

        $resolution = new Resolution($meeting, $item, $kind, $wording, count($meeting->getResolutions()) + 1);
        if ($kind === ResolutionKind::Election) {
            $resolution->setOffice($office);
            foreach (array_unique($candidates, SORT_REGULAR) as $member) {
                $resolution->addCandidate(new Candidate($resolution, $member, $member->getDisplayName()));
            }
        }
        $meeting->addResolution($resolution);
        $this->entityManager->persist($resolution);
        $this->entityManager->flush();
        $this->meetings->log($meeting, ResolutionChanged::PREPARED, $resolution, $actor);

        return $resolution;
    }

    public function drop(Resolution $resolution, User $actor): bool
    {
        $meeting = $resolution->getMeeting();
        if (!$resolution->isPrepared() || $meeting->isClosed()) {
            return false;
        }

        $this->meetings->log($meeting, ResolutionChanged::DROPPED, $resolution, $actor);
        $meeting->removeResolution($resolution);
        $this->entityManager->remove($resolution);
        $this->entityManager->flush();

        return true;
    }

    public function openRefusal(Resolution $resolution): ?TranslatableMessage
    {
        $meeting = $resolution->getMeeting();
        if ($meeting->isClosed() || !$resolution->isPrepared()) {
            return new TranslatableMessage('association_admin_meeting.refusal_closed');
        }
        if ($this->voting($meeting) !== null) {
            return new TranslatableMessage('association_admin_meeting.refusal_vote_open');
        }
        if ($meeting->getAssembly()->isCircular()) {
            return null;
        }
        if (!$this->meetings->quorate($meeting)) {
            return new TranslatableMessage('association_admin_meeting.refusal_quorum', ['%needed%' => (int) $this->meetings->quorumNeeded($meeting)]);
        }

        return null;
    }

    public function openVote(Resolution $resolution, bool $secret, User $actor): ?TranslatableMessage
    {
        $refusal = $this->openRefusal($resolution);
        if ($refusal !== null) {
            return $refusal;
        }

        $meeting = $resolution->getMeeting();
        $assembly = $meeting->getAssembly();
        if ($secret && $assembly->isCircular()) {
            return new TranslatableMessage('association_admin_meeting.refusal_circular_secret');
        }
        $parameters = $this->bylaws->parametersInForceOn($assembly->getOrganization(), $meeting->getOpenedAt());
        $majority = $parameters->votes->majorityFor($resolution->getKind(), $assembly->getBody(), $assembly->isCircular());
        $weightPresent = $assembly->isCircular() ? 0 : $this->meetings->weightPresent($meeting, $resolution);
        $resolution->open($secret, $majority, $weightPresent, $this->clock->now());
        $this->entityManager->flush();
        $this->meetings->log($meeting, ResolutionChanged::VOTE_OPENED, $resolution, $actor);

        return null;
    }

    /**
     * @param array<int, int> $candidateVotes candidate id => room votes
     */
    public function countRoom(Resolution $resolution, int $yes, int $no, int $abstain, array $candidateVotes, User $actor): ?TranslatableMessage
    {
        if (!$resolution->isVoting()) {
            return new TranslatableMessage('association_admin_meeting.refusal_not_voting');
        }
        $refusal = $this->applyRoomCounts($resolution, $yes, $no, $abstain, $candidateVotes);
        if ($refusal !== null) {
            return $refusal;
        }

        $this->entityManager->flush();
        $this->meetings->log($resolution->getMeeting(), ResolutionChanged::COUNTED, $resolution, $actor);

        return null;
    }

    public function mayCast(Resolution $resolution, Elector $voter): bool
    {
        $meeting = $resolution->getMeeting();
        if ($voter->getMeeting() !== $meeting || !$resolution->isVoting() || $resolution->isExcluded($voter)) {
            return false;
        }

        return $voter->getPresence() === Presence::Online && $this->meetings->allowsOnline($meeting);
    }

    public function cast(Resolution $resolution, Elector $voter, ?Choice $choice, ?Candidate $candidate, User $actor): ?TranslatableMessage
    {
        $validChoice = $resolution->isElection()
            ? $candidate !== null && $candidate->getResolution() === $resolution || $choice !== null && $choice !== Choice::Yes
            : $choice !== null && $candidate === null;
        if (!$this->mayCast($resolution, $voter) || !$validChoice) {
            return new TranslatableMessage('association_membership.vote_refused');
        }

        $refusal = $this->entityManager->wrapInTransaction(function () use ($resolution, $voter, $choice, $candidate, $actor): ?TranslatableMessage {
            $this->entityManager->lock($resolution, LockMode::PESSIMISTIC_WRITE);
            $this->entityManager->refresh($resolution);
            foreach ($resolution->getCandidates() as $known) {
                $this->entityManager->refresh($known);
            }
            if (!$resolution->isVoting()) {
                return new TranslatableMessage('association_membership.vote_refused');
            }
            $weight = $this->meetings->weightOf($voter, $resolution);
            $now = $this->clock->now();
            $existing = $this->casts->findOneFor($resolution, $voter);
            if ($existing !== null && $resolution->isSecret()) {
                return new TranslatableMessage('association_membership.vote_final');
            }
            if ($existing !== null) {
                $this->tallyOnline($resolution, $existing->getChoice(), $existing->getCandidate(), -$existing->getWeight());
                $existing->change($choice, $candidate, $weight, $now);
            }
            if ($existing === null) {
                $secret = $resolution->isSecret();
                $this->entityManager->persist(new Cast($resolution, $voter, $secret ? null : $choice, $secret ? null : $candidate, $weight, $now));
            }
            $this->tallyOnline($resolution, $choice, $candidate, $weight);
            $this->entityManager->flush();

            return null;
        });
        if ($refusal === null) {
            $this->meetings->log($resolution->getMeeting(), ResolutionChanged::CAST, $resolution, $actor);
        }

        return $refusal;
    }

    public function exclude(Resolution $resolution, Elector $voter, string $reason, User $actor): ?TranslatableMessage
    {
        $reason = mb_substr(trim($this->sanitizer->toPlainText($reason)), 0, 191);
        $meeting = $resolution->getMeeting();
        if (!$resolution->isPrepared() || $meeting->isClosed() || $voter->getMeeting() !== $meeting || $resolution->isExcluded($voter)) {
            return new TranslatableMessage('association_admin_meeting.refusal_exclusion');
        }
        if ($reason === '') {
            return new TranslatableMessage('association_admin_meeting.refusal_reason');
        }

        $exclusion = new Exclusion($resolution, $voter, $reason, $this->clock->now());
        $resolution->exclude($exclusion);
        $this->entityManager->persist($exclusion);
        $this->entityManager->flush();
        $this->meetings->log($meeting, ResolutionChanged::EXCLUDED, $resolution, $actor);

        return null;
    }

    public function liftExclusion(Resolution $resolution, Elector $voter, User $actor): bool
    {
        $exclusion = $resolution->exclusionOf($voter);
        if ($exclusion === null || !$resolution->isPrepared() || $resolution->getMeeting()->isClosed()) {
            return false;
        }

        $resolution->lift($exclusion);
        $this->entityManager->flush();
        $this->meetings->log($resolution->getMeeting(), ResolutionChanged::EXCLUSION_LIFTED, $resolution, $actor);

        return true;
    }

    public function closeRefusal(Resolution $resolution): ?TranslatableMessage
    {
        if (!$resolution->isVoting()) {
            return new TranslatableMessage('association_admin_meeting.refusal_not_voting');
        }

        return $this->exceedsRefusal($resolution);
    }

    public function close(Resolution $resolution, User $actor): ?TranslatableMessage
    {
        $refusal = $this->closeRefusal($resolution);
        if ($refusal !== null) {
            return $refusal;
        }

        $this->decide($resolution);
        $this->entityManager->flush();
        $change = $resolution->isAwaiting() ? ResolutionChanged::AWAITING : ResolutionChanged::DECIDED;
        $this->meetings->log($resolution->getMeeting(), $change, $resolution, $actor);

        return null;
    }

    /**
     * @return list<Elector>
     */
    public function assentChoices(Resolution $resolution): array
    {
        $given = [];
        foreach ($resolution->getAssents() as $assent) {
            $given[spl_object_id($assent->getVoter())] = true;
        }

        $choices = [];
        foreach ($resolution->getMeeting()->getVoters() as $voter) {
            $absent = !$voter->isPresent() && $voter->getProxyHolder() === null;
            if ($absent && !$resolution->isExcluded($voter) && !isset($given[spl_object_id($voter)])) {
                $choices[] = $voter;
            }
        }

        return $choices;
    }

    public function recordAssent(Resolution $resolution, Elector $voter, DateTimeImmutable $receivedOn, User $actor): ?TranslatableMessage
    {
        $eligible = in_array($voter, $this->assentChoices($resolution), true);
        if (!$resolution->isAwaiting() || !$eligible || $receivedOn > $this->clock->now()) {
            return new TranslatableMessage('association_admin_meeting.refusal_assent');
        }

        $assent = new Assent($resolution, $voter, $receivedOn, $this->clock->now());
        $resolution->addAssent($assent);
        $this->entityManager->persist($assent);
        if ($this->rulebook($resolution)->carried(Majority::AllMembers, $this->tally($resolution))) {
            $resolution->decide(ResolutionOutcome::Carried, $this->clock->now());
        }
        $this->entityManager->flush();
        $this->meetings->log($resolution->getMeeting(), ResolutionChanged::ASSENTED, $resolution, $actor);

        return null;
    }

    public function rejectAwaiting(Resolution $resolution, User $actor): bool
    {
        if (!$resolution->isAwaiting()) {
            return false;
        }

        $resolution->decide(ResolutionOutcome::Rejected, $this->clock->now());
        $this->entityManager->flush();
        $this->meetings->log($resolution->getMeeting(), ResolutionChanged::DECIDED, $resolution, $actor);

        return true;
    }

    /**
     * @param array<int, int> $candidateVotes candidate id => room votes
     */
    public function correct(Resolution $resolution, int $yes, int $no, int $abstain, array $candidateVotes, string $reason, User $actor): ?TranslatableMessage
    {
        $reason = mb_substr(trim($this->sanitizer->toPlainText($reason)), 0, self::TEXT_MAX);
        $applied = $resolution->electedCandidate()?->getTerm() !== null;
        if (!$resolution->isClosed() || $resolution->getMeeting()->isClosed() || $applied) {
            return new TranslatableMessage('association_admin_meeting.refusal_correct');
        }
        if ($reason === '') {
            return new TranslatableMessage('association_admin_meeting.refusal_reason');
        }
        $refusal = $this->applyRoomCounts($resolution, $yes, $no, $abstain, $candidateVotes) ?? $this->exceedsRefusal($resolution);
        if ($refusal !== null) {
            $this->entityManager->refresh($resolution);

            return $refusal;
        }

        $previous = $resolution->getCorrection();
        $resolution->correct($previous === null ? $reason : $previous . "\n" . $reason);
        $this->decide($resolution);
        $this->entityManager->flush();
        $this->meetings->log($resolution->getMeeting(), ResolutionChanged::CORRECTED, $resolution, $actor);

        return null;
    }

    public function mayHoldSecondRound(Resolution $resolution): bool
    {
        $followed = false;
        foreach ($resolution->getMeeting()->getResolutions() as $other) {
            $followed = $followed || $other->getPrevious() === $resolution;
        }
        $failed = $resolution->isClosed() && $resolution->electedCandidate() === null;
        $firstRound = $resolution->isElection() && $resolution->getRound() === 1;
        $contested = count($resolution->getCandidates()) > 1;

        return $failed && $firstRound && $contested && !$followed;
    }

    public function secondRound(Resolution $resolution, User $actor): ?TranslatableMessage
    {
        $meeting = $resolution->getMeeting();
        if ($meeting->isClosed() || !$this->mayHoldSecondRound($resolution)) {
            return new TranslatableMessage('association_admin_meeting.refusal_second_round');
        }

        $strongest = $resolution->getCandidates();
        usort($strongest, static fn(Candidate $a, Candidate $b): int => [$b->votes(), $a->getId()] <=> [$a->votes(), $b->getId()]);
        $round = new Resolution(
            $meeting,
            $resolution->getAgendaItem(),
            ResolutionKind::Election,
            $resolution->getWording(),
            count($meeting->getResolutions()) + 1,
        );
        $round->followUp($resolution);
        foreach (array_slice($strongest, 0, 2) as $candidate) {
            $round->addCandidate(new Candidate($round, $candidate->getMember(), $candidate->getName()));
        }
        $meeting->addResolution($round);
        $this->entityManager->persist($round);
        $this->entityManager->flush();
        $this->meetings->log($meeting, ResolutionChanged::SECOND_ROUND, $round, $actor);

        return null;
    }

    public function answer(Candidate $candidate, bool $accepted, DateTimeImmutable $on, User $actor): ?TranslatableMessage
    {
        $resolution = $candidate->getResolution();
        $tooEarly = $on->format('Y-m-d') < $resolution->getMeeting()->getOpenedAt()->format('Y-m-d');
        if (!$candidate->isElected() || $candidate->getTerm() !== null || $tooEarly || $on > $this->clock->now()) {
            return new TranslatableMessage('association_admin_meeting.refusal_answer');
        }

        if ($accepted) {
            $candidate->accept($on);
        } else {
            $candidate->refuse($on);
        }
        $this->entityManager->flush();
        $this->meetings->log($resolution->getMeeting(), ResolutionChanged::ANSWERED, $resolution, $actor);

        return null;
    }

    public function applyToOffice(Candidate $candidate, User $actor): ?TranslatableMessage
    {
        $resolution = $candidate->getResolution();
        $office = $resolution->getOffice();
        $member = $candidate->getMember();
        $acceptedOn = $candidate->getAcceptedOn();
        if (!$candidate->isElected() || $acceptedOn === null || $office === null || $member === null || $candidate->getTerm() !== null) {
            return new TranslatableMessage('association_admin_meeting.refusal_apply');
        }

        $meetingDay = $resolution->getMeeting()->getOpenedAt()->setTime(0, 0);
        $startsOn = max($acceptedOn, $meetingDay);
        $term = $this->offices->draftTerm($office, $member, $startsOn);
        $term->setPlannedEndOn($this->offices->plannedEndFor($office, $startsOn));
        $succeeds = $this->succession($office);
        $violations = $this->offices->appointViolations($term, $succeeds);
        if ($violations !== []) {
            return $violations[0];
        }

        $this->offices->appoint($term, $succeeds, $actor);
        $candidate->becomes($term);
        $this->entityManager->flush();
        $this->meetings->log($resolution->getMeeting(), ResolutionChanged::APPLIED, $resolution, $actor);

        return null;
    }

    public function tally(Resolution $resolution): Tally
    {
        $electorate = $resolution->getMeeting()->getElectorate() - count($resolution->getExclusions());
        $weightPresent = (int) $resolution->getWeightPresent();

        return new Tally($resolution->yes(), $resolution->no(), $resolution->abstain(), $weightPresent, $electorate, count($resolution->getAssents()));
    }

    private function decide(Resolution $resolution): void
    {
        $now = $this->clock->now();
        $majority = $resolution->getMajority() ?? Majority::Simple;
        $rulebook = $this->rulebook($resolution);
        if ($resolution->isElection()) {
            $candidates = $resolution->getCandidates();
            $votes = array_map(static fn(Candidate $candidate): int => $candidate->votes(), $candidates);
            $elected = $rulebook->elected($votes, $resolution->no(), $resolution->abstain(), $resolution->getRound(), $majority);
            foreach ($candidates as $index => $candidate) {
                $candidate->elect($index === $elected);
            }
            $resolution->decide($elected === null ? ResolutionOutcome::Rejected : ResolutionOutcome::Carried, $now);

            return;
        }

        $tally = $this->tally($resolution);
        if ($rulebook->carried($majority, $tally)) {
            $resolution->decide(ResolutionOutcome::Carried, $now);

            return;
        }
        $consentsCouldCarry = $majority === Majority::AllMembers && $tally->no === 0 && $tally->abstain === 0 && $tally->yes > 0;
        if ($consentsCouldCarry && !$resolution->isClosed()) {
            $resolution->await();

            return;
        }
        $resolution->decide(ResolutionOutcome::Rejected, $now);
    }

    /**
     * @param array<int, int> $candidateVotes
     */
    private function applyRoomCounts(Resolution $resolution, int $yes, int $no, int $abstain, array $candidateVotes): ?TranslatableMessage
    {
        if (min($yes, $no, $abstain, ...array_values($candidateVotes ?: [0])) < 0) {
            return new TranslatableMessage('association_admin_meeting.refusal_counts');
        }

        $resolution->countRoom($resolution->isElection() ? 0 : $yes, $no, $abstain);
        foreach ($resolution->getCandidates() as $candidate) {
            $candidate->setRoomVotes($candidateVotes[(int) $candidate->getId()] ?? 0);
        }

        return null;
    }

    private function exceedsRefusal(Resolution $resolution): ?TranslatableMessage
    {
        $present = (int) $resolution->getWeightPresent();
        if ($resolution->votesCast() > $present) {
            return new TranslatableMessage('association_admin_meeting.refusal_exceeds', ['%present%' => $present]);
        }

        return null;
    }

    private function tallyOnline(Resolution $resolution, ?Choice $choice, ?Candidate $candidate, int $weight): void
    {
        if ($candidate !== null) {
            $candidate->countOnline($weight);

            return;
        }
        if ($choice !== null) {
            $resolution->countOnline($choice, $weight);
        }
    }

    private function succession(Office $office): ?Term
    {
        $preselected = $this->offices->preselectedSuccession($office);
        if ($preselected !== null) {
            return $preselected;
        }
        if (count($this->offices->holders($office)) < $office->getSeats()) {
            return null;
        }

        return $this->offices->successionChoices($office)[0] ?? null;
    }

    private function rulebook(Resolution $resolution): RulebookInterface
    {
        return $this->bylaws->rulebook($resolution->getMeeting()->getAssembly()->getOrganization());
    }
}
