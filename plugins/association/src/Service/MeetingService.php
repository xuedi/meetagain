<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Activity\ActivityService;
use App\Entity\User;
use DateTimeImmutable;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Activity\Messages\ResolutionChanged;
use Plugin\Association\Entity\Assembly;
use Plugin\Association\Entity\AssemblyForm;
use Plugin\Association\Entity\AssemblyState;
use Plugin\Association\Entity\Elector;
use Plugin\Association\Entity\Meeting;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\Presence;
use Plugin\Association\Entity\Resolution;
use Plugin\Association\Jurisdiction\Tally;
use Plugin\Association\Repository\MeetingRepository;
use Plugin\Association\Repository\MemberRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Translation\TranslatableMessage;

readonly class MeetingService
{
    public function __construct(
        private MeetingRepository $meetings,
        private MemberRepository $members,
        private BylawsService $bylaws,
        private ActivityService $activity,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {}

    public function now(): DateTimeImmutable
    {
        return $this->clock->now();
    }

    public function live(Organization $organization): ?Meeting
    {
        $meeting = $this->meetings->findOpen($organization, $this->clock->now()->setTime(0, 0));

        return $meeting !== null && $this->isLive($meeting) ? $meeting : null;
    }

    public function latestClosed(Organization $organization): ?Meeting
    {
        return $this->meetings->findLatestClosed($organization);
    }

    public function isLive(Meeting $meeting): bool
    {
        return !$meeting->isClosed() && $meeting->getOpenedAt()->format('Y-m-d') === $this->clock->now()->format('Y-m-d');
    }

    public function allowsOnline(Meeting $meeting): bool
    {
        return $meeting->getAssembly()->getForm()->isOnline() && $this->isLive($meeting);
    }

    public function meetingDay(Assembly $assembly): ?DateTimeImmutable
    {
        return $assembly->getConvocation()?->getMeetingStartsAt()->setTime(0, 0);
    }

    public function openRefusal(Assembly $assembly, DateTimeImmutable $openedAt): ?TranslatableMessage
    {
        $meetingDay = $this->meetingDay($assembly);
        if ($assembly->getMeeting() !== null) {
            return new TranslatableMessage('association_admin_meeting.refusal_opened_already');
        }
        if ($meetingDay === null || $assembly->getStoredState() !== AssemblyState::Convened) {
            return new TranslatableMessage('association_admin_meeting.refusal_not_convened');
        }
        if ($this->clock->now() < $meetingDay) {
            return new TranslatableMessage('association_admin_meeting.refusal_before_day');
        }
        if ($openedAt->format('Y-m-d') !== $meetingDay->format('Y-m-d') || $openedAt > $this->clock->now()) {
            return new TranslatableMessage('association_admin_meeting.refusal_opened_at');
        }

        return null;
    }

    public function open(Assembly $assembly, User $actor, ?Member $chair, ?Member $minuteTaker, DateTimeImmutable $openedAt): Meeting|TranslatableMessage
    {
        $refusal = $this->openRefusal($assembly, $openedAt);
        if ($refusal !== null) {
            return $refusal;
        }
        $organization = $assembly->getOrganization();
        if ($chair === null || $chair->getOrganization() !== $organization || $minuteTaker !== null && $minuteTaker->getOrganization() !== $organization) {
            return new TranslatableMessage('association_admin_meeting.refusal_chair');
        }

        $parameters = $this->bylaws->parametersInForceOn($organization, $openedAt);
        $rulebook = $this->bylaws->rulebook($organization);
        $meeting = new Meeting(
            assembly: $assembly,
            openedAt: $openedAt,
            openedBy: $actor,
            chair: $chair,
            chairName: $chair->getDisplayName(),
            minuteTaker: $minuteTaker,
            minuteTakerName: $minuteTaker?->getDisplayName(),
            bylawsLabel: $this->bylaws->inForceOn($organization, $openedAt)?->getLabel(),
            jurisdiction: $rulebook->getJurisdiction(),
            rulebookVersion: $rulebook->version(),
            quorumPercent: $parameters->votes->quorumPercent,
            proxiesPerHolder: $parameters->votes->proxiesPerHolder,
        );
        foreach ($this->electorate($organization, $openedAt) as $member) {
            $meeting->addVoter(Elector::of($meeting, $member));
        }
        $this->entityManager->persist($meeting);
        $this->entityManager->flush();
        $this->log($meeting, ResolutionChanged::MEETING_OPENED, null, $actor);

        return $meeting;
    }

    /**
     * @return list<Member>
     */
    public function electorate(Organization $organization, DateTimeImmutable $at): array
    {
        $day = $at->format('Y-m-d');
        $electorate = [];
        foreach ($this->members->findCurrent($organization, $at) as $member) {
            $type = $member->getMembershipType();
            if ($member->getJoinedOn()->format('Y-m-d') <= $day && ($type === null || $type->hasVotingRight())) {
                $electorate[] = $member;
            }
        }

        return $electorate;
    }

    /**
     * @return list<TranslatableMessage>
     */
    public function warnings(Assembly $assembly): array
    {
        if ($assembly->getForm() !== AssemblyForm::Virtual) {
            return [];
        }

        $meeting = $assembly->getMeeting();
        $unlinked = 0;
        if ($meeting !== null) {
            foreach ($meeting->getVoters() as $voter) {
                $unlinked += $voter->getMember()?->getUser() === null ? 1 : 0;
            }
        } else {
            foreach ($this->electorate($assembly->getOrganization(), $this->clock->now()) as $member) {
                $unlinked += $member->getUser() === null ? 1 : 0;
            }
        }

        return $unlinked === 0 ? [] : [new TranslatableMessage('association_admin_meeting.warning_unlinked', ['%count%' => $unlinked])];
    }

    public function voter(Meeting $meeting, int $id): ?Elector
    {
        foreach ($meeting->getVoters() as $voter) {
            if ($voter->getId() === $id) {
                return $voter;
            }
        }

        return null;
    }

    public function voterFor(Meeting $meeting, Member $member): ?Elector
    {
        foreach ($meeting->getVoters() as $voter) {
            if ($voter->getMember() === $member) {
                return $voter;
            }
        }

        return null;
    }

    /**
     * @return list<Elector>
     */
    public function proxiesHeldBy(Elector $holder): array
    {
        $givers = [];
        foreach ($holder->getMeeting()->getVoters() as $voter) {
            if ($voter->getProxyHolder() === $holder) {
                $givers[] = $voter;
            }
        }

        return $givers;
    }

    public function weightOf(Elector $voter): int
    {
        return 1 + count($this->proxiesHeldBy($voter));
    }

    public function weightPresent(Meeting $meeting): int
    {
        $weight = 0;
        foreach ($meeting->getVoters() as $voter) {
            if ($voter->isPresent()) {
                $weight += $this->weightOf($voter);
            }
        }

        return $weight;
    }

    /**
     * @return array<string, int>
     */
    public function presence(Meeting $meeting): array
    {
        $counts = ['room' => 0, 'online' => 0, 'proxies' => 0];
        foreach ($meeting->getVoters() as $voter) {
            if ($voter->getPresence() === Presence::Room) {
                ++$counts['room'];
            }
            if ($voter->getPresence() === Presence::Online) {
                ++$counts['online'];
            }
            if ($voter->getProxyHolder()?->isPresent() === true) {
                ++$counts['proxies'];
            }
        }

        return $counts;
    }

    public function quorate(Meeting $meeting): bool
    {
        $tally = new Tally(0, 0, 0, $this->weightPresent($meeting), $meeting->getElectorate());

        return $this->bylaws->rulebook($meeting->getAssembly()->getOrganization())->quorate($tally, $meeting->getQuorumPercent());
    }

    public function quorumNeeded(Meeting $meeting): ?int
    {
        $percent = $meeting->getQuorumPercent();

        return $percent === null ? null : (int) ceil(($meeting->getElectorate() * $percent) / 100);
    }

    public function checkIn(Elector $voter, Presence $presence, ?User $actor): bool
    {
        $meeting = $voter->getMeeting();
        $online = $presence === Presence::Online;
        if ($meeting->isClosed() || $presence === Presence::Absent || $online && !$this->allowsOnline($meeting)) {
            return false;
        }

        $this->entityManager->wrapInTransaction(function () use ($meeting, $voter, $presence): void {
            $this->entityManager->lock($meeting, LockMode::PESSIMISTIC_WRITE);
            $arriving = !$voter->isPresent() && $voter->getProxyHolder() === null;
            $voter->checkIn($presence, $this->clock->now());
            if ($arriving) {
                $this->admit($meeting, $this->weightOf($voter));
            }
            $this->entityManager->flush();
        });

        return true;
    }

    public function checkOut(Elector $voter): bool
    {
        $meeting = $voter->getMeeting();
        if ($meeting->isClosed() || !$voter->isPresent()) {
            return false;
        }

        $this->entityManager->wrapInTransaction(function () use ($meeting, $voter): void {
            $this->entityManager->lock($meeting, LockMode::PESSIMISTIC_WRITE);
            $voter->checkOut($this->clock->now());
            $this->entityManager->flush();
        });

        return true;
    }

    public function grantProxy(Elector $giver, Elector $holder, DateTimeImmutable $receivedOn, User $actor): ?TranslatableMessage
    {
        $meeting = $giver->getMeeting();
        if (!$meeting->areProxiesAllowed()) {
            return new TranslatableMessage('association_admin_meeting.refusal_proxies_off');
        }
        $sameMeeting = $holder->getMeeting() === $meeting && $giver !== $holder;
        if ($meeting->isClosed() || !$sameMeeting || $giver->isPresent() || !$holder->isPresent() || $receivedOn > $this->clock->now()) {
            return new TranslatableMessage('association_admin_meeting.refusal_proxy');
        }
        $limit = (int) $meeting->getProxiesPerHolder();
        if (count($this->proxiesHeldBy($holder)) >= $limit) {
            return new TranslatableMessage('association_admin_meeting.refusal_proxy_limit', ['%limit%' => $limit]);
        }

        $giver->grantProxy($holder, $receivedOn);
        $this->admit($meeting, 1);
        $this->entityManager->flush();
        $this->log($meeting, ResolutionChanged::PROXY_GRANTED, null, $actor);

        return null;
    }

    public function revokeProxy(Elector $giver, User $actor): bool
    {
        if ($giver->getMeeting()->isClosed() || $giver->getProxyHolder() === null) {
            return false;
        }

        $giver->grantProxy(null, null);
        $this->entityManager->flush();
        $this->log($giver->getMeeting(), ResolutionChanged::PROXY_REVOKED, null, $actor);

        return true;
    }

    public function closeRefusal(Meeting $meeting, DateTimeImmutable $closedAt): ?TranslatableMessage
    {
        if ($meeting->isClosed()) {
            return new TranslatableMessage('association_admin_meeting.refusal_closed');
        }
        foreach ($meeting->getResolutions() as $resolution) {
            if ($resolution->isVoting() || $resolution->isAwaiting()) {
                return new TranslatableMessage('association_admin_meeting.refusal_close_pending');
            }
        }
        if ($closedAt < $meeting->getOpenedAt() || $closedAt > $this->clock->now()) {
            return new TranslatableMessage('association_admin_meeting.refusal_closed_at');
        }

        return null;
    }

    public function close(Meeting $meeting, DateTimeImmutable $closedAt, User $actor): ?TranslatableMessage
    {
        $refusal = $this->closeRefusal($meeting, $closedAt);
        if ($refusal !== null) {
            return $refusal;
        }

        $meeting->close($closedAt);
        $this->entityManager->flush();
        $this->log($meeting, ResolutionChanged::MEETING_CLOSED, null, $actor);

        return null;
    }

    public function log(Meeting $meeting, string $change, ?Resolution $resolution, ?User $actor): void
    {
        $this->activity->log(ResolutionChanged::TYPE, $actor, [
            'assembly_id' => $meeting->getAssembly()->getId(),
            'resolution_id' => $resolution?->getId(),
            'change' => $change,
        ]);
    }

    private function admit(Meeting $meeting, int $weight): void
    {
        foreach ($meeting->getResolutions() as $resolution) {
            $resolution->admit($weight);
        }
    }
}
