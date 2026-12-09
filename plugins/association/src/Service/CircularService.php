<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Entity\User;
use DateTimeImmutable;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Activity\Messages\ResolutionChanged;
use Plugin\Association\Emails\ReplyReceipt;
use Plugin\Association\Entity\Cast;
use Plugin\Association\Entity\Choice;
use Plugin\Association\Entity\DeliveryChannel;
use Plugin\Association\Entity\Elector;
use Plugin\Association\Entity\Resolution;
use Plugin\Association\Entity\ResolutionOutcome;
use Plugin\Association\Jurisdiction\Majority;
use Plugin\Association\Repository\CastRepository;
use Plugin\Association\Repository\ResolutionRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

readonly class CircularService
{
    public function __construct(
        private ResolutionService $resolutions,
        private MeetingService $meetings,
        private BylawsService $bylaws,
        private CastRepository $casts,
        private ResolutionRepository $register,
        private ReplyReceipt $receipt,
        private TranslatorInterface $translator,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {}

    public function mayReply(Resolution $resolution, Elector $voter): bool
    {
        $meeting = $resolution->getMeeting();
        if (!$meeting->getAssembly()->isCircular() || $voter->getMeeting() !== $meeting || !$resolution->isVoting() || $resolution->isExcluded($voter)) {
            return false;
        }

        return $this->accepts($resolution, $this->clock->now()) && $this->resolutions->castOf($resolution, $voter) === null;
    }

    public function reply(Resolution $resolution, Elector $voter, ?Choice $choice, User $actor): ?TranslatableMessage
    {
        if ($choice === null || !$this->mayReply($resolution, $voter)) {
            return new TranslatableMessage('association_membership.vote_refused');
        }

        $refusal = $this->entityManager->wrapInTransaction(function () use ($resolution, $voter, $choice, $actor): ?TranslatableMessage {
            $this->entityManager->lock($resolution, LockMode::PESSIMISTIC_WRITE);
            $this->entityManager->refresh($resolution);
            if (!$resolution->isVoting() || $this->casts->findOneFor($resolution, $voter) !== null) {
                return new TranslatableMessage('association_membership.vote_final');
            }
            $this->store($resolution, $voter, $choice, null, $this->clock->now(), $actor);

            return null;
        });
        if ($refusal === null) {
            $this->meetings->log($resolution->getMeeting(), ResolutionChanged::CAST, $resolution, $actor);
            $this->sendReceipt($resolution, $voter, $choice);
        }

        return $refusal;
    }

    public function record(
        Resolution $resolution,
        Elector $voter,
        Choice $choice,
        DeliveryChannel $channel,
        DateTimeImmutable $receivedOn,
        User $actor,
    ): ?TranslatableMessage {
        $meeting = $resolution->getMeeting();
        $dispatchedOn = $meeting->getAssembly()->getConvocation()?->getDispatchedAt()->setTime(0, 0);
        $receivedOn = $receivedOn->setTime(0, 0);
        $inWindow = $dispatchedOn !== null && $receivedOn >= $dispatchedOn && $receivedOn <= $this->clock->now() && $this->accepts($resolution, $receivedOn);
        $eligible = $voter->getMeeting() === $meeting && !$resolution->isExcluded($voter);
        if (!$meeting->getAssembly()->isCircular() || !$resolution->isVoting() || !$eligible || !$inWindow) {
            return new TranslatableMessage('association_admin_meeting.refusal_reply');
        }

        $refusal = $this->entityManager->wrapInTransaction(function () use ($resolution, $voter, $choice, $channel, $receivedOn, $actor): ?TranslatableMessage {
            $this->entityManager->lock($resolution, LockMode::PESSIMISTIC_WRITE);
            $this->entityManager->refresh($resolution);
            if ($this->casts->findOneFor($resolution, $voter) !== null) {
                return new TranslatableMessage('association_membership.vote_final');
            }
            $this->store($resolution, $voter, $choice, $channel, $receivedOn, $actor);

            return null;
        });
        if ($refusal === null) {
            $this->meetings->log($meeting, ResolutionChanged::REPLY_RECORDED, $resolution, $actor);
        }

        return $refusal;
    }

    /**
     * @return list<Cast>
     */
    public function replies(Resolution $resolution): array
    {
        return $resolution->getId() === null ? [] : $this->casts->findBy(['resolution' => $resolution], ['id' => 'ASC']);
    }

    public function closeRefusal(Resolution $resolution): ?TranslatableMessage
    {
        $meeting = $resolution->getMeeting();
        if (!$meeting->getAssembly()->isCircular() || !$resolution->isVoting()) {
            return new TranslatableMessage('association_admin_meeting.refusal_not_voting');
        }
        $deadlinePassed = !$this->accepts($resolution, $this->clock->now());
        if (!$deadlinePassed && count($this->replies($resolution)) < $this->resolutions->tally($resolution)->electorate) {
            return new TranslatableMessage('association_admin_meeting.refusal_circular_pending');
        }

        return null;
    }

    public function close(Resolution $resolution, User $actor): ?TranslatableMessage
    {
        $refusal = $this->closeRefusal($resolution);
        if ($refusal !== null) {
            return $refusal;
        }

        $meeting = $resolution->getMeeting();
        $assembly = $meeting->getAssembly();
        $organization = $assembly->getOrganization();
        $now = $this->clock->now();
        $this->entityManager->wrapInTransaction(function () use ($resolution, $meeting, $assembly, $organization, $now): void {
            $this->entityManager->lock($organization, LockMode::PESSIMISTIC_WRITE);
            $tally = $this->resolutions->tally($resolution);
            $rulebook = $this->bylaws->rulebook($organization);
            $quorate = $rulebook->quorate($tally, $meeting->getQuorumPercent());
            $carried = $quorate && $rulebook->carried($resolution->getMajority() ?? Majority::AllMembers, $tally);
            $resolution->decide($carried ? ResolutionOutcome::Carried : ResolutionOutcome::Rejected, $now);
            $year = (int) $now->format('Y');
            $resolution->enter($year, $this->register->lastRegisterSequence($organization, $year, $assembly->getBody()) + 1);
            $meeting->close($now);
            $this->entityManager->flush();
        });
        $this->meetings->log($meeting, ResolutionChanged::DECIDED, $resolution, $actor);
        $this->meetings->log($meeting, ResolutionChanged::MEETING_CLOSED, null, $actor);

        return null;
    }

    public function respondBy(Resolution $resolution): ?DateTimeImmutable
    {
        return $resolution->getMeeting()->getAssembly()->getConvocation()?->getRespondBy();
    }

    private function accepts(Resolution $resolution, DateTimeImmutable $on): bool
    {
        $respondBy = $this->respondBy($resolution);

        return $respondBy !== null && $on->format('Y-m-d') <= $respondBy->format('Y-m-d');
    }

    private function store(Resolution $resolution, Elector $voter, Choice $choice, ?DeliveryChannel $channel, DateTimeImmutable $receivedOn, User $actor): void
    {
        $cast = new Cast($resolution, $voter, $choice, null, 1, $this->clock->now());
        $checksum = $resolution->getMeeting()->getAssembly()->getConvocation()?->getChecksum();
        $cast->declare($channel, $receivedOn, $actor, $checksum);
        $this->entityManager->persist($cast);
        $resolution->admit(1);
        $resolution->countOnline($choice, 1);
        $this->entityManager->flush();
    }

    private function sendReceipt(Resolution $resolution, Elector $voter, Choice $choice): void
    {
        $member = $voter->getMember();
        if ($member === null) {
            return;
        }

        $assembly = $resolution->getMeeting()->getAssembly();
        $locale = $assembly->getLocale();
        $this->receipt->send([
            'member' => $member,
            'locale' => $locale,
            'title' => $assembly->getTitle(),
            'statement' => sprintf('%s: %s', $this->translator->trans($choice->label(), [], null, $locale), $resolution->getWording()),
            'declaredAt' => $this->clock->now(),
        ]);
    }
}
