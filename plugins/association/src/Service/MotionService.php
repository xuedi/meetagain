<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Activity\ActivityService;
use App\Entity\User;
use App\Service\Security\ContentSanitizer;
use DateTimeImmutable;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Activity\Messages\MotionChanged;
use Plugin\Association\Emails\MotionAdmitted;
use Plugin\Association\Emails\MotionReceived;
use Plugin\Association\Emails\MotionRefused;
use Plugin\Association\Entity\AgendaItem;
use Plugin\Association\Entity\Assembly;
use Plugin\Association\Entity\AssemblyState;
use Plugin\Association\Entity\Body;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Motion;
use Plugin\Association\Entity\MotionChannel;
use Plugin\Association\Entity\MotionKind;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Repository\MotionRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Translation\TranslatableMessage;

readonly class MotionService
{
    public const int TITLE_MAX = 191;
    public const int TEXT_MAX = 10000;

    public function __construct(
        private MotionRepository $motions,
        private AssemblyService $assemblies,
        private BylawsService $bylaws,
        private ContentSanitizer $sanitizer,
        private MotionReceived $receivedMail,
        private MotionAdmitted $admittedMail,
        private MotionRefused $refusedMail,
        private ActivityService $activity,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {}

    public function find(Organization $organization, int $id): ?Motion
    {
        return $this->motions->findOneOfOrganization($organization, $id);
    }

    /**
     * @return list<Motion>
     */
    public function all(Organization $organization): array
    {
        return $this->motions->findForOrganization($organization);
    }

    /**
     * @return list<Motion>
     */
    public function forAssembly(Assembly $assembly): array
    {
        return $this->motions->findForAssembly($assembly);
    }

    /**
     * @return list<Motion>
     */
    public function forMember(Member $member): array
    {
        return $this->motions->findForMember($member);
    }

    /**
     * @return list<Motion>
     */
    public function receivedInScope(?string $scopeId): array
    {
        return $this->motions->findReceivedForScope($scopeId);
    }

    public function inboxCount(Organization $organization): int
    {
        return $this->motions->countReceivedInInbox($organization);
    }

    /**
     * @return array{open: bool, assembly: ?Assembly, lastDay: ?DateTimeImmutable, late: bool, urgentAllowed: bool}
     */
    public function window(Organization $organization): array
    {
        $parameters = $this->bylaws->parametersInForceOn($organization, $this->today());
        if ($parameters->motionDeadlineDays === null) {
            return ['open' => false, 'assembly' => null, 'lastDay' => null, 'late' => false, 'urgentAllowed' => false];
        }

        $next = $this->assemblies->nextConvened($organization);
        $lastDay = $next === null ? null : $this->lastMotionDay($next);
        $late = $lastDay !== null && $this->today() > $lastDay;

        return [
            'open' => true,
            'assembly' => $next,
            'lastDay' => $lastDay,
            'late' => $late,
            'urgentAllowed' => $late && $parameters->urgentMotionsAllowed,
        ];
    }

    public function lastMotionDay(Assembly $assembly): ?DateTimeImmutable
    {
        $convocation = $assembly->getConvocation();
        $meeting = $convocation === null ? $assembly->meetingStartsAt() : $convocation->getMeetingStartsAt();
        $organization = $assembly->getOrganization();
        $days = $this->bylaws->parametersInForceOn($organization, $this->today())->motionDeadlineDays;
        if ($meeting === null || $days === null) {
            return null;
        }

        return $this->bylaws->rulebook($organization)->lastMotionDay($meeting, $days);
    }

    public function deadlinePassed(Assembly $assembly): bool
    {
        $lastDay = $this->lastMotionDay($assembly);

        return $lastDay !== null && $this->today() > $lastDay;
    }

    public function isTimely(Motion $motion): bool
    {
        $assembly = $motion->getAssembly();

        return $assembly !== null && $this->isTimelyFor($motion, $assembly);
    }

    public function submit(
        Member $member,
        User $user,
        MotionKind $kind,
        string $title,
        string $wording,
        ?string $reasoning,
        bool $urgent,
    ): Motion|TranslatableMessage {
        $window = $this->window($member->getOrganization());
        if (!$window['open']) {
            return new TranslatableMessage('association_motions.refusal_closed');
        }
        if ($urgent && $window['late'] && $kind->isFundamental()) {
            return new TranslatableMessage('association_motions.refusal_fundamental_urgent');
        }

        $assembly = $window['assembly'];
        $isUrgent = $urgent && $window['urgentAllowed'];
        if ($window['late'] && !$isUrgent) {
            $assembly = null;
        }

        return $this->create($member, $assembly, $kind, MotionChannel::Online, $isUrgent, $title, $wording, $reasoning, $this->clock->now(), $user);
    }

    public function record(
        Member $member,
        User $actor,
        ?Assembly $assembly,
        MotionKind $kind,
        MotionChannel $channel,
        DateTimeImmutable $receivedOn,
        string $title,
        string $wording,
        ?string $reasoning,
        bool $urgent,
    ): Motion|TranslatableMessage {
        $now = $this->clock->now();
        $day = $receivedOn->setTime(0, 0);
        $foreign = $assembly !== null && $assembly->getOrganization() !== $member->getOrganization();
        if ($channel === MotionChannel::Online || $day > $this->today() || $foreign) {
            return new TranslatableMessage('association_admin_motions.refusal_record');
        }
        if ($assembly !== null && $assembly->getStoredState() === AssemblyState::Cancelled) {
            return new TranslatableMessage('association_admin_motions.refusal_assembly_closed');
        }

        $isUrgent = !$kind->isFundamental() && ($urgent || $channel === MotionChannel::Meeting);
        $receivedAt = $day->format('Y-m-d') === $now->format('Y-m-d') ? $now : $day;

        return $this->create($member, $assembly, $kind, $channel, $isUrgent, $title, $wording, $reasoning, $receivedAt, $actor);
    }

    public function mayEdit(Motion $motion): bool
    {
        return $motion->isReceived() && $motion->getChannel() !== MotionChannel::Online;
    }

    public function update(Motion $motion, MotionKind $kind, string $title, string $wording, ?string $reasoning, User $actor): bool
    {
        $title = $this->plain($title, self::TITLE_MAX);
        $wording = $this->plain($wording, self::TEXT_MAX);
        if (!$this->mayEdit($motion) || $title === '' || $wording === '') {
            return false;
        }

        $motion->setKind($kind);
        $motion->setTitle($title);
        $motion->setWording($wording);
        $motion->setReasoning($this->optional($reasoning));
        if ($kind->isFundamental()) {
            $motion->setUrgent(false);
        }
        $this->entityManager->flush();
        $this->log($motion, MotionChanged::UPDATED, $actor);

        return true;
    }

    /**
     * @return list<Assembly>
     */
    public function admissionChoices(Organization $organization): array
    {
        $choices = [];
        foreach ($this->assemblies->all($organization, Body::Members) as $assembly) {
            $state = $assembly->getStoredState();
            if ($assembly->isGeneralMeeting() && ($state === AssemblyState::Draft || $state === AssemblyState::Convened)) {
                $choices[] = $assembly;
            }
        }

        return $choices;
    }

    public function admit(Motion $motion, Assembly $assembly, User $actor): ?TranslatableMessage
    {
        $refusal = $this->admissionRefusal($motion, $assembly);
        if ($refusal !== null) {
            return $refusal;
        }

        $item = $this->agendaItemFor($motion, $assembly);
        $motion->admit($assembly, $item, $actor, $this->clock->now());
        $this->admittedMail->send(['motion' => $motion], false);
        $this->entityManager->flush();
        $this->log($motion, MotionChanged::ADMITTED, $actor);

        return null;
    }

    public function refuse(Motion $motion, string $reason, User $actor): ?TranslatableMessage
    {
        $reason = $this->plain($reason, self::TEXT_MAX);
        if ($reason === '') {
            return new TranslatableMessage('association_admin_motions.refusal_reason_missing');
        }
        if (!$motion->isReceived()) {
            return new TranslatableMessage('association_admin_motions.refusal_decided');
        }

        $motion->refuse($reason, $actor, $this->clock->now());
        $this->refusedMail->send(['motion' => $motion], false);
        $this->entityManager->flush();
        $this->log($motion, MotionChanged::REFUSED, $actor);

        return null;
    }

    public function carry(Motion $motion, User $actor): bool
    {
        if (!$motion->isReceived() || $motion->getAssembly() === null) {
            return false;
        }

        $motion->carry();
        $this->entityManager->flush();
        $this->log($motion, MotionChanged::CARRIED, $actor);

        return true;
    }

    public function mayWithdraw(Motion $motion): bool
    {
        $assembly = $motion->getAssembly();
        $open = $motion->isReceived() || $motion->isAdmitted();
        $started = $assembly !== null && $assembly->stateAt($this->clock->now()) === AssemblyState::Held;

        return $open && !$started;
    }

    public function withdraw(Motion $motion, User $actor): bool
    {
        if (!$this->mayWithdraw($motion)) {
            return false;
        }

        $assembly = $motion->getAssembly();
        $item = $motion->getAgendaItem();
        if ($assembly !== null && $assembly->isDraft() && $item !== null) {
            $this->assemblies->detachAgendaItem($assembly, $item);
        }
        $motion->withdraw($actor, $this->clock->now());
        $this->entityManager->flush();
        $this->log($motion, MotionChanged::WITHDRAWN, $actor);

        return true;
    }

    private function admissionRefusal(Motion $motion, Assembly $assembly): ?TranslatableMessage
    {
        if (!$motion->isReceived()) {
            return new TranslatableMessage('association_admin_motions.refusal_decided');
        }
        $closed = $assembly->getStoredState() === AssemblyState::Cancelled || !$assembly->isGeneralMeeting();
        if ($assembly->getOrganization() !== $motion->getOrganization() || $closed) {
            return new TranslatableMessage('association_admin_motions.refusal_assembly_closed');
        }
        if ($assembly->isDraft()) {
            return null;
        }
        if ($motion->getKind()->isFundamental()) {
            return new TranslatableMessage('association_admin_motions.refusal_fundamental');
        }
        $urgentAllowed = $this->bylaws->parametersInForceOn($assembly->getOrganization(), $this->today())->urgentMotionsAllowed;
        $admittedAsUrgent = $motion->isUrgent() && $urgentAllowed;
        if (!$this->isTimelyFor($motion, $assembly) && !$admittedAsUrgent) {
            return new TranslatableMessage('association_admin_motions.refusal_late');
        }

        return null;
    }

    private function agendaItemFor(Motion $motion, Assembly $assembly): AgendaItem
    {
        if (!$assembly->isDraft()) {
            return $assembly->appendSupplement($motion->getTitle(), null);
        }

        $item = new AgendaItem($assembly, count($assembly->getAgenda()) + 1, $motion->getTitle(), null);
        $assembly->addAgendaItem($item);

        return $item;
    }

    private function isTimelyFor(Motion $motion, Assembly $assembly): bool
    {
        $lastDay = $this->lastMotionDay($assembly);

        return $lastDay !== null && $motion->getReceivedAt()->setTime(0, 0) <= $lastDay;
    }

    private function create(
        Member $member,
        ?Assembly $assembly,
        MotionKind $kind,
        MotionChannel $channel,
        bool $urgent,
        string $title,
        string $wording,
        ?string $reasoning,
        DateTimeImmutable $receivedAt,
        User $enteredBy,
    ): Motion|TranslatableMessage {
        $title = $this->plain($title, self::TITLE_MAX);
        $wording = $this->plain($wording, self::TEXT_MAX);
        if ($title === '' || $wording === '') {
            return new TranslatableMessage('association_motions.refusal_text_missing');
        }

        $organization = $member->getOrganization();
        $reasoning = $this->optional($reasoning);
        $motion = $this->entityManager->wrapInTransaction(function () use (
            $organization,
            $member,
            $assembly,
            $kind,
            $channel,
            $urgent,
            $title,
            $wording,
            $reasoning,
            $receivedAt,
            $enteredBy,
        ): Motion {
            $this->entityManager->lock($organization, LockMode::PESSIMISTIC_WRITE);
            $number = $this->motions->findHighestNumber($organization) + 1;
            $motion = new Motion($member, $assembly, $number, $kind, $channel, $urgent, $title, $wording, $reasoning, $receivedAt, $enteredBy);
            $this->entityManager->persist($motion);
            $this->receivedMail->send(['motion' => $motion, 'deadline' => $this->deadlineOutcome($motion)], false);
            $this->entityManager->flush();

            return $motion;
        });

        $this->log($motion, MotionChanged::RECEIVED, $enteredBy);

        return $motion;
    }

    private function deadlineOutcome(Motion $motion): string
    {
        if ($motion->getAssembly() === null) {
            return MotionReceived::INBOX;
        }
        if ($this->isTimely($motion)) {
            return MotionReceived::TIMELY;
        }

        return $motion->isUrgent() ? MotionReceived::URGENT : MotionReceived::LATE;
    }

    private function plain(string $text, int $max): string
    {
        return mb_substr(trim($this->sanitizer->toPlainText($text)), 0, $max);
    }

    private function optional(?string $text): ?string
    {
        $plain = $this->plain((string) $text, self::TEXT_MAX);

        return $plain === '' ? null : $plain;
    }

    private function today(): DateTimeImmutable
    {
        return $this->clock->now()->setTime(0, 0);
    }

    private function log(Motion $motion, string $change, ?User $actor): void
    {
        $this->activity->log(MotionChanged::TYPE, $actor, [
            'motion_id' => $motion->getId(),
            'number' => $motion->getNumber(),
            'change' => $change,
        ]);
    }
}
