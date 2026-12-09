<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Activity\ActivityService;
use App\DateFormat\DateStyle;
use App\DateFormat\Kind;
use App\DateFormat\Styles;
use App\DateFormat\TimeStyle;
use App\Entity\User;
use App\Service\Security\ContentSanitizer;
use DateTimeImmutable;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Activity\Messages\MinutesChanged;
use Plugin\Association\Entity\Assembly;
use Plugin\Association\Entity\AssemblyForm;
use Plugin\Association\Entity\Body;
use Plugin\Association\Entity\Meeting;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Minutes;
use Plugin\Association\Entity\MinutesState;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\Resolution;
use Plugin\Association\Entity\ResolutionKind;
use Plugin\Association\Entity\ResolutionOutcome;
use Plugin\Association\Entity\Signature;
use Plugin\Association\Entity\SignatureKind;
use Plugin\Association\Entity\SignatureRole;
use Plugin\Association\Jurisdiction\MinutesSigners;
use Plugin\Association\Repository\MemberRepository;
use Plugin\Association\Repository\MinutesRepository;
use Plugin\Association\Repository\ResolutionRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Twig\Environment;

readonly class MinutesService
{
    public const int TEXT_MAX = 10000;

    public function __construct(
        private MeetingService $meetings,
        private BylawsService $bylaws,
        private OfficeService $offices,
        private MemberRepository $members,
        private MinutesRepository $minutes,
        private ResolutionRepository $resolutions,
        private ActivityService $activity,
        private ContentSanitizer $sanitizer,
        private Environment $twig,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {}

    public function today(): DateTimeImmutable
    {
        return $this->clock->now()->setTime(0, 0);
    }

    public function latest(Meeting $meeting): ?Minutes
    {
        $versions = $meeting->getMinutes();

        return $versions === [] ? null : $versions[count($versions) - 1];
    }

    public function published(Meeting $meeting): ?Minutes
    {
        $published = null;
        foreach ($meeting->getMinutes() as $minutes) {
            if ($minutes->isFrozen()) {
                $published = $minutes;
            }
        }

        return $published;
    }

    public function find(Meeting $meeting, int $id): ?Minutes
    {
        foreach ($meeting->getMinutes() as $minutes) {
            if ($minutes->getId() === $id) {
                return $minutes;
            }
        }

        return null;
    }

    public function findReadable(Organization $organization, int $id, User $user, bool $seesBoardRecords): ?Minutes
    {
        $minutes = $this->minutes->find($id);
        if ($minutes === null || $minutes->getMeeting()->getAssembly()->getOrganization() !== $organization) {
            return null;
        }
        $readable = $seesBoardRecords || !$minutes->getMeeting()->getAssembly()->isBoard();

        return match ($minutes->getState()) {
            MinutesState::Frozen, MinutesState::Superseded => $readable ? $minutes : null,
            MinutesState::Signing => $this->isSigner($minutes, $user) ? $minutes : null,
            MinutesState::Draft => null,
        };
    }

    public function successor(Minutes $minutes): ?Minutes
    {
        foreach ($minutes->getMeeting()->getMinutes() as $version) {
            if ($version->getSupersedes() === $minutes) {
                return $version;
            }
        }

        return null;
    }

    /**
     * @return list<Minutes>
     */
    public function frozen(Organization $organization, Body $body = Body::Members): array
    {
        return $this->ofBody($this->minutes->findInState($organization, MinutesState::Frozen), $body);
    }

    public function signersFor(Meeting $meeting): MinutesSigners
    {
        $assembly = $meeting->getAssembly();
        $parameters = $this->bylaws->parametersInForceOn($assembly->getOrganization(), $meeting->getOpenedAt());

        return $assembly->isBoard() ? $parameters->board->minutesSigners : $parameters->minutesSigners;
    }

    public function startRefusal(Meeting $meeting): ?TranslatableMessage
    {
        if ($meeting->getAssembly()->isCircular()) {
            return new TranslatableMessage('association_minutes.refusal_circular');
        }
        if (!$meeting->isClosed()) {
            return new TranslatableMessage('association_minutes.refusal_meeting_open');
        }
        if ($this->latest($meeting) !== null) {
            return new TranslatableMessage('association_minutes.refusal_exists');
        }

        return null;
    }

    public function start(Meeting $meeting, User $actor): Minutes|TranslatableMessage
    {
        $refusal = $this->startRefusal($meeting);
        if ($refusal !== null) {
            return $refusal;
        }

        $minutes = new Minutes($meeting, 1, $this->signersFor($meeting), $actor, $this->clock->now());
        $this->entityManager->persist($minutes);
        $this->entityManager->flush();
        $this->log($minutes, MinutesChanged::STARTED, $actor);

        return $minutes;
    }

    public function correctionRefusal(Minutes $minutes): ?TranslatableMessage
    {
        if (!$minutes->isFrozen()) {
            return new TranslatableMessage('association_minutes.refusal_state');
        }
        if ($this->latest($minutes->getMeeting()) !== $minutes) {
            return new TranslatableMessage('association_minutes.refusal_exists');
        }

        return null;
    }

    public function correct(Minutes $minutes, string $reason, User $actor): Minutes|TranslatableMessage
    {
        $refusal = $this->correctionRefusal($minutes);
        if ($refusal !== null) {
            return $refusal;
        }
        $reason = $this->clean($reason);
        if ($reason === '') {
            return new TranslatableMessage('association_minutes.refusal_reason');
        }

        $meeting = $minutes->getMeeting();
        $correction = new Minutes($meeting, $minutes->getVersion() + 1, $this->signersFor($meeting), $actor, $this->clock->now(), $minutes, $reason);
        $this->entityManager->persist($correction);
        $this->entityManager->flush();
        $this->log($correction, MinutesChanged::CORRECTION_STARTED, $actor);

        return $correction;
    }

    /**
     * @return list<string>
     */
    public function noteKeys(Meeting $meeting): array
    {
        $keys = [Minutes::NOTE_OPENING];
        foreach ($meeting->getAssembly()->getAgenda() as $item) {
            $keys[] = (string) $item->getPosition();
        }
        $keys[] = Minutes::NOTE_CLOSING;

        return $keys;
    }

    /**
     * @param array<array-key, mixed> $notes
     */
    public function saveNotes(Minutes $minutes, array $notes, User $actor): ?TranslatableMessage
    {
        if (!$minutes->isDraft()) {
            return new TranslatableMessage('association_minutes.refusal_state');
        }

        $clean = [];
        foreach ($this->noteKeys($minutes->getMeeting()) as $key) {
            $note = $this->clean((string) ($notes[$key] ?? ''));
            if ($note !== '') {
                $clean[$key] = $note;
            }
        }
        $minutes->setNotes($clean);
        $this->entityManager->flush();
        $this->log($minutes, MinutesChanged::NOTES_SAVED, $actor);

        return null;
    }

    public function render(Minutes $minutes): string
    {
        $meeting = $minutes->getMeeting();
        $assembly = $meeting->getAssembly();
        $locale = $minutes->getLocale();
        $styles = new Styles(DateStyle::Written, TimeStyle::H24);
        $closedAt = $meeting->getClosedAt();
        $items = [];
        foreach ($assembly->getAgenda() as $item) {
            $resolutions = [];
            foreach ($meeting->getResolutions() as $resolution) {
                if ($resolution->getAgendaItem() === $item && $resolution->isClosed()) {
                    $resolutions[] = ['resolution' => $resolution, 'answeredOn' => $this->answeredOn($resolution, $styles, $locale)];
                }
            }
            $items[] = ['item' => $item, 'note' => $minutes->note((string) $item->getPosition()), 'resolutions' => $resolutions];
        }

        return $this->twig->render('@Association/minutes/document.html.twig', [
            'minutes' => $minutes,
            'meeting' => $meeting,
            'assembly' => $assembly,
            'locale' => $locale,
            'day' => $styles->format($meeting->getOpenedAt(), Kind::Date, $locale),
            'openedAt' => $styles->format($meeting->getOpenedAt(), Kind::Time, $locale),
            'closedAt' => $closedAt === null ? null : $styles->format($closedAt, Kind::Time, $locale),
            'venue' => $this->venue($assembly),
            'presence' => $this->meetings->presence($meeting),
            'quorumNeeded' => $this->meetings->quorumNeeded($meeting),
            'items' => $items,
        ]);
    }

    public function submitRefusal(Minutes $minutes): ?TranslatableMessage
    {
        if (!$minutes->isDraft()) {
            return new TranslatableMessage('association_minutes.refusal_state');
        }
        $meeting = $minutes->getMeeting();
        if (!$meeting->isClosed()) {
            return new TranslatableMessage('association_minutes.refusal_meeting_open');
        }
        foreach ($meeting->getResolutions() as $resolution) {
            $elected = $resolution->electedCandidate();
            if ($elected !== null && !$elected->isAnswered()) {
                return new TranslatableMessage('association_minutes.refusal_unanswered', ['%name%' => $elected->getName()]);
            }
        }
        foreach ($this->signersFor($meeting)->roles() as $role) {
            if ($role !== SignatureRole::Board && $this->roleName($meeting, $role) === '') {
                return new TranslatableMessage('association_minutes.refusal_role_empty', ['%role%' => new TranslatableMessage($role->label())]);
            }
        }

        return null;
    }

    public function submit(Minutes $minutes, User $actor): ?TranslatableMessage
    {
        $refusal = $this->submitRefusal($minutes);
        if ($refusal !== null) {
            return $refusal;
        }

        $minutes->submit($this->signersFor($minutes->getMeeting()), $this->render($minutes), $this->clock->now());
        $this->entityManager->flush();
        $this->log($minutes, MinutesChanged::SUBMITTED, $actor);

        return null;
    }

    public function reopen(Minutes $minutes, User $actor): ?TranslatableMessage
    {
        if (!$minutes->isSigning()) {
            return new TranslatableMessage('association_minutes.refusal_state');
        }

        $minutes->reopen();
        $this->entityManager->flush();
        $this->log($minutes, MinutesChanged::REOPENED, $actor);

        return null;
    }

    public function roleName(Meeting $meeting, SignatureRole $role): string
    {
        return match ($role) {
            SignatureRole::Chair => $meeting->getChairName(),
            SignatureRole::MinuteTaker => (string) $meeting->getMinuteTakerName(),
            SignatureRole::Board => '',
        };
    }

    /**
     * @return list<Member>
     */
    public function boardChoices(Minutes $minutes): array
    {
        $meeting = $minutes->getMeeting();
        $organization = $meeting->getAssembly()->getOrganization();
        $choices = [];
        foreach ([$meeting->getOpenedAt(), $this->today()] as $day) {
            foreach ($this->offices->boardMembersOn($organization, $day) as $member) {
                $choices[(int) $member->getId()] = $member;
            }
        }

        return array_values($choices);
    }

    /**
     * @return list<SignatureRole>
     */
    public function rolesFor(Minutes $minutes, User $user): array
    {
        if (!$minutes->isSigning()) {
            return [];
        }
        $member = $this->members->findOneForUser($minutes->getMeeting()->getAssembly()->getOrganization(), $user);
        if ($member === null) {
            return [];
        }

        $roles = [];
        $signed = $this->hasSigned($minutes, $member);
        foreach ($minutes->missingRoles() as $role) {
            if (!($signed && $role === SignatureRole::Board) && $this->mayHold($minutes->getMeeting(), $role, $member, $this->today())) {
                $roles[] = $role;
            }
        }

        return $roles;
    }

    /**
     * @return list<array{minutes: Minutes, roles: list<SignatureRole>}>
     */
    public function awaiting(Organization $organization, User $user, Body $body = Body::Members): array
    {
        $awaiting = [];
        foreach ($this->ofBody($this->minutes->findInState($organization, MinutesState::Signing), $body) as $minutes) {
            $roles = $this->rolesFor($minutes, $user);
            if ($roles !== []) {
                $awaiting[] = ['minutes' => $minutes, 'roles' => $roles];
            }
        }

        return $awaiting;
    }

    public function signOnline(Minutes $minutes, SignatureRole $role, User $user): ?TranslatableMessage
    {
        $organization = $minutes->getMeeting()->getAssembly()->getOrganization();
        $frozen = $this->entityManager->wrapInTransaction(function () use ($minutes, $role, $user, $organization): ?bool {
            $this->entityManager->lock($minutes, LockMode::PESSIMISTIC_WRITE);
            $member = $this->members->findOneForUser($organization, $user);
            if ($member === null || !in_array($role, $this->rolesFor($minutes, $user), true)) {
                return null;
            }
            $now = $this->clock->now();
            $minutes->sign(
                new Signature($minutes, $role, $member, $member->getDisplayName(), SignatureKind::Online, $user, $now, $now, (string) $minutes->getChecksum()),
            );

            return $this->freezeWhenComplete($minutes);
        });
        if ($frozen === null) {
            return new TranslatableMessage('association_minutes.refusal_not_signer');
        }
        $this->logSignature($minutes, $frozen, $user);

        return null;
    }

    public function recordPaper(Minutes $minutes, SignatureRole $role, ?Member $boardMember, ?DateTimeImmutable $signedOn, User $actor): ?TranslatableMessage
    {
        $signedOn = $signedOn?->setTime(0, 0);
        $refusal = $this->paperRefusal($minutes, $role, $boardMember, $signedOn);
        if ($refusal !== null || $signedOn === null) {
            return $refusal ?? new TranslatableMessage('association_minutes.refusal_signed_on');
        }

        $meeting = $minutes->getMeeting();
        $member = match ($role) {
            SignatureRole::Chair => $meeting->getChair(),
            SignatureRole::MinuteTaker => $meeting->getMinuteTaker(),
            SignatureRole::Board => $boardMember,
        };
        $name = $role === SignatureRole::Board && $boardMember !== null ? $boardMember->getDisplayName() : $this->roleName($meeting, $role);
        $frozen = $this->entityManager->wrapInTransaction(function () use ($minutes, $role, $member, $name, $signedOn, $actor): bool {
            $this->entityManager->lock($minutes, LockMode::PESSIMISTIC_WRITE);
            $minutes->sign(
                new Signature($minutes, $role, $member, $name, SignatureKind::Paper, $actor, $signedOn, $this->clock->now(), (string) $minutes->getChecksum()),
            );

            return $this->freezeWhenComplete($minutes);
        });
        $this->logSignature($minutes, $frozen, $actor);

        return null;
    }

    /**
     * @return list<Resolution>
     */
    public function register(Organization $organization, ?int $year, ?ResolutionKind $kind, ?ResolutionOutcome $outcome, ?Body $body = null): array
    {
        return $this->resolutions->findRegister($organization, $year, $kind, $outcome, $body);
    }

    /**
     * @return list<int>
     */
    public function registerYears(Organization $organization): array
    {
        return $this->resolutions->registerYears($organization);
    }

    private function paperRefusal(Minutes $minutes, SignatureRole $role, ?Member $boardMember, ?DateTimeImmutable $signedOn): ?TranslatableMessage
    {
        if (!$minutes->isSigning() || !in_array($role, $minutes->missingRoles(), true)) {
            return new TranslatableMessage('association_minutes.refusal_state');
        }
        $meeting = $minutes->getMeeting();
        $meetingDay = $meeting->getOpenedAt()->setTime(0, 0);
        if ($signedOn === null || $signedOn < $meetingDay || $signedOn > $this->today()) {
            return new TranslatableMessage('association_minutes.refusal_signed_on');
        }
        if ($role !== SignatureRole::Board) {
            return null;
        }
        if ($boardMember === null || !$this->mayHold($meeting, $role, $boardMember, $signedOn)) {
            return new TranslatableMessage('association_minutes.refusal_board_member');
        }
        if ($this->hasSigned($minutes, $boardMember)) {
            return new TranslatableMessage('association_minutes.refusal_signed_twice');
        }

        return null;
    }

    private function isSigner(Minutes $minutes, User $user): bool
    {
        foreach ($minutes->getSignatures() as $signature) {
            if ($signature->isOnline() && $signature->getAccount() === $user) {
                return true;
            }
        }

        return $this->rolesFor($minutes, $user) !== [];
    }

    private function mayHold(Meeting $meeting, SignatureRole $role, Member $member, DateTimeImmutable $day): bool
    {
        $id = $member->getId();

        return match ($role) {
            SignatureRole::Chair => $id !== null && $meeting->getChair()?->getId() === $id,
            SignatureRole::MinuteTaker => $id !== null && $meeting->getMinuteTaker()?->getId() === $id,
            SignatureRole::Board => in_array($member, $this->offices->boardMembersOn($meeting->getAssembly()->getOrganization(), $day), true),
        };
    }

    private function hasSigned(Minutes $minutes, Member $member): bool
    {
        foreach ($minutes->getSignatures() as $signature) {
            if ($signature->getMember()?->getId() === $member->getId()) {
                return true;
            }
        }

        return false;
    }

    private function freezeWhenComplete(Minutes $minutes): bool
    {
        if ($minutes->missingRoles() !== []) {
            $this->entityManager->flush();

            return false;
        }

        $meeting = $minutes->getMeeting();
        $assembly = $meeting->getAssembly();
        $organization = $assembly->getOrganization();
        $this->entityManager->lock($organization, LockMode::PESSIMISTIC_WRITE);
        $year = (int) $meeting->getOpenedAt()->format('Y');
        $sequence = $this->resolutions->lastRegisterSequence($organization, $year, $assembly->getBody());
        foreach ($meeting->getResolutions() as $resolution) {
            if ($resolution->isClosed() && $resolution->getRegisterSequence() === null) {
                ++$sequence;
                $resolution->enter($year, $sequence);
            }
        }
        $minutes->freeze($this->clock->now());
        $minutes->getSupersedes()?->supersede();
        $this->entityManager->flush();

        return true;
    }

    private function answeredOn(Resolution $resolution, Styles $styles, string $locale): ?string
    {
        $elected = $resolution->electedCandidate();
        $day = $elected?->getAcceptedOn() ?? $elected?->getRefusedOn();

        return $day === null ? null : $styles->format($day, Kind::Date, $locale);
    }

    /**
     * @return list<string>|null
     */
    private function venue(Assembly $assembly): ?array
    {
        $place = trim((string) $assembly->getPlace());
        if ($assembly->isBoard()) {
            return $place === '' || $assembly->getForm() === AssemblyForm::Virtual ? null : [$place];
        }
        $location = $assembly->getEvent()?->getLocation();
        if ($location === null || $assembly->getForm() === AssemblyForm::Virtual) {
            return null;
        }

        return array_values(array_filter([
            $location->getName(),
            $location->getStreet(),
            trim(sprintf('%s %s', (string) $location->getPostcode(), (string) $location->getCity())),
        ]));
    }

    /**
     * @param list<Minutes> $versions
     * @return list<Minutes>
     */
    private function ofBody(array $versions, Body $body): array
    {
        return array_values(array_filter($versions, static fn(Minutes $minutes): bool => $minutes->getMeeting()->getAssembly()->getBody() === $body));
    }

    private function clean(string $text): string
    {
        return mb_substr(trim($this->sanitizer->toPlainText($text)), 0, self::TEXT_MAX);
    }

    private function logSignature(Minutes $minutes, bool $frozen, User $actor): void
    {
        $this->log($minutes, MinutesChanged::SIGNED, $actor);
        if ($frozen) {
            $this->log($minutes, MinutesChanged::FROZEN, $actor);
        }
    }

    private function log(Minutes $minutes, string $change, ?User $actor): void
    {
        $this->activity->log(MinutesChanged::TYPE, $actor, [
            'assembly_id' => $minutes->getMeeting()->getAssembly()->getId(),
            'version' => $minutes->getVersion(),
            'change' => $change,
        ]);
    }
}
