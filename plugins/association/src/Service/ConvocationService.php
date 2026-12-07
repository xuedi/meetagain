<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\DateFormat\DateStyle;
use App\DateFormat\Kind;
use App\DateFormat\Styles;
use App\DateFormat\TimeStyle;
use App\Entity\Event;
use App\Entity\User;
use App\Filter\Event\EventFilterService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Module\Email\Contract\BlocklistInterface;
use Plugin\Association\Activity\Messages\AssemblyChanged;
use Plugin\Association\Assembly\Readiness;
use Plugin\Association\Assembly\Recipient;
use Plugin\Association\Emails\AssemblyCancellation;
use Plugin\Association\Emails\AssemblyInvitation;
use Plugin\Association\Entity\Assembly;
use Plugin\Association\Entity\AssemblyForm;
use Plugin\Association\Entity\AssemblyState;
use Plugin\Association\Entity\Convocation;
use Plugin\Association\Entity\Delivery;
use Plugin\Association\Entity\DeliveryChannel;
use Plugin\Association\Entity\Member;
use Plugin\Association\Jurisdiction\InvitationChannel;
use Plugin\Association\Jurisdiction\Parameters;
use Plugin\Association\Repository\DeliveryRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Twig\Environment;

readonly class ConvocationService
{
    public function __construct(
        private AssemblyService $assemblies,
        private BylawsService $bylaws,
        private OfficeService $offices,
        private RegisterService $register,
        private MeetingService $meetings,
        private DeliveryRepository $deliveries,
        private EventFilterService $eventFilter,
        private BlocklistInterface $blocklist,
        private AssemblyInvitation $invitationMail,
        private AssemblyCancellation $cancellationMail,
        private Environment $twig,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {}

    /**
     * @param list<int> $handoverIds
     */
    public function readiness(Assembly $assembly, ?User $actor, array $handoverIds = []): Readiness
    {
        $organization = $assembly->getOrganization();
        $now = $this->clock->now();
        $today = $now->setTime(0, 0);
        $parameters = $this->bylaws->parametersInForceOn($organization, $today);
        $refusals = [];
        $warnings = [];

        // A sent invitation is frozen: a second dispatch would issue a second, different document.
        if (!$assembly->isDraft()) {
            $refusals[] = new TranslatableMessage('association_admin_assemblies.refusal_not_draft');
        }
        // The event carries date and venue; it must be upcoming, live and visible in this scope.
        $event = $assembly->getEvent();
        $eventRefusal = $this->eventRefusal($event, $now);
        if ($eventRefusal !== null) {
            $refusals[] = $eventRefusal;
        }
        // § 32 Abs. 1 S. 2 BGB: a resolution is valid only on an item the invitation names.
        if ($assembly->getAgenda() === []) {
            $refusals[] = new TranslatableMessage('association_admin_assemblies.refusal_agenda_empty');
        }
        // § 32 Abs. 2 BGB: hybrid unless the bylaws exclude it, virtual only by bylaws or member resolution.
        $formRefusal = $this->formRefusal($assembly, $parameters);
        if ($formRefusal !== null) {
            $refusals[] = $formRefusal;
        }

        // Every active and leaving member on the dispatch day must be reached; one missing member voids the assembly.
        $recipients = $this->recipients($assembly, $parameters, $handoverIds);
        $uncovered = count(array_filter($recipients, static fn(Recipient $recipient): bool => !$recipient->isCovered()));
        if ($recipients === []) {
            $refusals[] = new TranslatableMessage('association_admin_assemblies.refusal_no_members');
        }
        if ($uncovered > 0) {
            $refusals[] = new TranslatableMessage('association_admin_assemblies.refusal_uncovered', ['%count%' => $uncovered]);
        }

        // § 58 Nr. 4 BGB leaves the period to the bylaws; without one the board confirms, with one the slowest channel decides.
        $lastDays = [];
        if ($parameters->assemblyNoticeDays === null) {
            $warnings[] = new TranslatableMessage('association_admin_assemblies.warning_notice_missing');
        } elseif ($event !== null) {
            foreach (DeliveryChannel::cases() as $channel) {
                if (!$this->uses($recipients, $channel)) {
                    continue;
                }
                $lastDay = $this->lastDispatchDay($assembly, $event->getStart(), $parameters->assemblyNoticeDays, $channel);
                $lastDays[$channel->value] = $lastDay;
                if ($today > $lastDay) {
                    $refusals[] = new TranslatableMessage('association_admin_assemblies.refusal_too_late', [
                        '%channel%' => new TranslatableMessage($channel->label()),
                        '%date%' => $lastDay->format('Y-m-d'),
                    ]);
                }
            }
        }
        $undecided = $this->assemblies->undecidedMotions($assembly);
        if ($undecided > 0) {
            $warnings[] = new TranslatableMessage('association_admin_assemblies.warning_motions_undecided', ['%count%' => $undecided]);
        }
        // The bylaws name who convenes; a dispatcher without a board office only warns, the document then names none.
        if ($actor !== null && $this->dispatcherOffice($assembly, $actor) === null) {
            $warnings[] = new TranslatableMessage('association_admin_assemblies.warning_not_board');
        }
        array_push($warnings, ...$this->meetings->warnings($assembly));

        return new Readiness($refusals, $warnings, $parameters->assemblyNoticeDays === null, $recipients, $lastDays, $parameters);
    }

    /**
     * @param list<int> $handoverIds
     * @return list<TranslatableMessage>
     */
    public function dispatch(Assembly $assembly, User $actor, array $handoverIds, bool $confirmed): array
    {
        $readiness = $this->readiness($assembly, $actor, $handoverIds);
        if (!$readiness->mayDispatch()) {
            return $readiness->refusals;
        }
        if ($readiness->needsConfirmation && !$confirmed) {
            return [new TranslatableMessage('association_admin_assemblies.refusal_confirm')];
        }

        $event = $assembly->getEvent();
        if ($event === null) {
            return [new TranslatableMessage('association_admin_assemblies.refusal_event_missing')];
        }

        $now = $this->clock->now();
        $organization = $assembly->getOrganization();
        $bylaws = $this->bylaws->inForceOn($organization, $now);
        $rulebook = $this->bylaws->rulebook($organization);
        $convocation = new Convocation(
            assembly: $assembly,
            body: $this->render($assembly, $event),
            locale: $assembly->getLocale(),
            meetingStartsAt: $event->getStart(),
            noticeDays: $readiness->parameters->assemblyNoticeDays,
            bylawsLabel: $bylaws?->getLabel(),
            jurisdiction: $rulebook->getJurisdiction(),
            rulebookVersion: $rulebook->version(),
            dispatchedBy: $actor,
            dispatcherName: trim((string) $actor->getName()),
            dispatcherOffice: $this->dispatcherOffice($assembly, $actor),
            dispatchedAt: $now,
        );
        $this->entityManager->persist($convocation);
        $assembly->convene($convocation);

        $mails = [];
        foreach ($readiness->recipients as $recipient) {
            if ($recipient->channel === null) {
                continue;
            }
            $delivery = new Delivery($assembly, $recipient->member, $recipient->channel, $recipient->address, $now);
            if ($recipient->channel === DeliveryChannel::Email) {
                $delivery->record($now, null);
                $mails[] = $delivery;
            }
            $this->entityManager->persist($delivery);
        }
        $this->entityManager->flush();

        foreach ($mails as $delivery) {
            $this->invitationMail->send(['delivery' => $delivery], false);
        }
        $this->entityManager->flush();
        $this->assemblies->log($assembly, AssemblyChanged::CONVENED, $actor);

        return [];
    }

    /**
     * @return list<Delivery>
     */
    public function deliveries(Assembly $assembly): array
    {
        return $this->deliveries->findForAssembly($assembly);
    }

    public function findDelivery(Assembly $assembly, int $id): ?Delivery
    {
        return $this->deliveries->findOneOfAssembly($assembly, $id);
    }

    /**
     * @return array<int, true> delivery id => true
     */
    public function lateDeliveryIds(Assembly $assembly): array
    {
        $convocation = $assembly->getConvocation();
        $noticeDays = $convocation?->getNoticeDays();
        if ($convocation === null || $noticeDays === null) {
            return [];
        }

        $late = [];
        foreach ($this->deliveries($assembly) as $delivery) {
            $deliveredOn = $delivery->getDeliveredOn();
            $lastDay = $this->lastDispatchDay($assembly, $convocation->getMeetingStartsAt(), $noticeDays, $delivery->getChannel());
            if ($deliveredOn !== null && $deliveredOn > $lastDay) {
                $late[(int) $delivery->getId()] = true;
            }
        }

        return $late;
    }

    public function isOpen(Assembly $assembly): bool
    {
        return $assembly->stateAt($this->clock->now()) === AssemblyState::Convened;
    }

    public function eventMoved(Assembly $assembly): bool
    {
        $convocation = $assembly->getConvocation();
        $event = $assembly->getEvent();
        if ($convocation === null || $assembly->getStoredState() !== AssemblyState::Convened) {
            return false;
        }

        return $event === null || $event->getStart()->format('Y-m-d H:i') !== $convocation->getMeetingStartsAt()->format('Y-m-d H:i');
    }

    /**
     * @return list<Recipient>
     */
    public function latecomers(Assembly $assembly): array
    {
        if (!$this->isOpen($assembly)) {
            return [];
        }

        $invited = [];
        foreach ($this->deliveries($assembly) as $delivery) {
            $invited[(int) $delivery->getMember()->getId()] = true;
        }
        $parameters = $this->bylaws->parametersInForceOn($assembly->getOrganization(), $this->register->today());

        $latecomers = [];
        foreach ($this->register->current($assembly->getOrganization()) as $member) {
            if (!isset($invited[(int) $member->getId()])) {
                $latecomers[] = $this->recipient($member, $parameters->invitationChannel, false);
            }
        }

        return $latecomers;
    }

    public function inviteLate(Assembly $assembly, int $memberId, bool $handover, User $actor): bool
    {
        $recipient = null;
        foreach ($this->latecomers($assembly) as $latecomer) {
            if ($latecomer->member->getId() === $memberId) {
                $recipient = $latecomer;
            }
        }
        $channel = $handover ? DeliveryChannel::Handover : $recipient?->channel;
        if ($recipient === null || $channel === null) {
            return false;
        }

        $now = $this->clock->now();
        $address = $handover ? $this->postalAddress($recipient->member) : $recipient->address;
        $delivery = new Delivery($assembly, $recipient->member, $channel, $address, $now);
        if ($channel === DeliveryChannel::Email) {
            $delivery->record($now, null);
        }
        $this->entityManager->persist($delivery);
        $this->entityManager->flush();
        if ($channel === DeliveryChannel::Email) {
            $this->invitationMail->send(['delivery' => $delivery]);
        }
        $this->assemblies->log($assembly, AssemblyChanged::INVITED, $actor);

        return true;
    }

    public function markLettersPosted(Assembly $assembly, DateTimeImmutable $postedOn, User $actor): int
    {
        if (!$this->mayRecordOn($assembly, $postedOn)) {
            return 0;
        }

        $count = 0;
        foreach ($this->deliveries($assembly) as $delivery) {
            if ($delivery->getChannel() === DeliveryChannel::Letter && $delivery->isPending()) {
                $delivery->record($postedOn, null);
                ++$count;
            }
        }
        if ($count > 0) {
            $this->entityManager->flush();
            $this->assemblies->log($assembly, AssemblyChanged::POSTED, $actor);
        }

        return $count;
    }

    public function recordHandover(Delivery $delivery, DateTimeImmutable $handedOverOn, ?string $note, User $actor): bool
    {
        $assembly = $delivery->getAssembly();
        $isHandover = $delivery->getChannel() === DeliveryChannel::Handover;
        if (!$isHandover || !$delivery->isPending() || !$this->mayRecordOn($assembly, $handedOverOn)) {
            return false;
        }

        $note = trim((string) $note);
        $delivery->record($handedOverOn, $note === '' ? null : mb_substr($note, 0, 191));
        $this->entityManager->flush();
        $this->assemblies->log($assembly, AssemblyChanged::HANDED_OVER, $actor);

        return true;
    }

    /**
     * @return list<Delivery>
     */
    public function letters(Assembly $assembly): array
    {
        return array_values(array_filter(
            $this->deliveries($assembly),
            static fn(Delivery $delivery): bool => $delivery->getChannel() === DeliveryChannel::Letter,
        ));
    }

    public function cancel(Assembly $assembly, User $actor): bool
    {
        if (!$this->isOpen($assembly)) {
            return false;
        }

        $assembly->cancel($this->clock->now());
        $this->assemblies->releaseMotions($assembly, $actor);
        foreach ($this->deliveries($assembly) as $delivery) {
            if ($delivery->getChannel() === DeliveryChannel::Email) {
                $this->cancellationMail->send(['delivery' => $delivery], false);
            }
        }
        $this->entityManager->flush();
        $this->assemblies->log($assembly, AssemblyChanged::CANCELLED, $actor);

        return true;
    }

    public function postalAddress(Member $member): ?string
    {
        $street = trim((string) $member->getStreet());
        $postalCode = trim((string) $member->getPostalCode());
        $city = trim((string) $member->getCity());
        if ($street === '' || $postalCode === '' || $city === '') {
            return null;
        }

        return sprintf("%s\n%s\n%s %s", $member->getDisplayName(), $street, $postalCode, $city);
    }

    private function lastDispatchDay(Assembly $assembly, DateTimeImmutable $meetingAt, int $noticeDays, DeliveryChannel $channel): DateTimeImmutable
    {
        return $this->bylaws->rulebook($assembly->getOrganization())->lastDispatchDay($meetingAt, $noticeDays, $channel);
    }

    private function mayRecordOn(Assembly $assembly, DateTimeImmutable $day): bool
    {
        $convocation = $assembly->getConvocation();
        if ($convocation === null || $assembly->getStoredState() === AssemblyState::Draft) {
            return false;
        }
        $date = $day->format('Y-m-d');

        return $date >= $convocation->getDispatchedAt()->format('Y-m-d') && $date <= $this->register->today()->format('Y-m-d');
    }

    private function eventRefusal(?Event $event, DateTimeImmutable $now): ?TranslatableMessage
    {
        if ($event === null || !$this->eventFilter->isEventAccessible((int) $event->getId())) {
            return new TranslatableMessage('association_admin_assemblies.refusal_event_missing');
        }
        if ($event->isCanceled()) {
            return new TranslatableMessage('association_admin_assemblies.refusal_event_canceled');
        }

        return $event->getStart() <= $now ? new TranslatableMessage('association_admin_assemblies.refusal_event_past') : null;
    }

    private function formRefusal(Assembly $assembly, Parameters $parameters): ?TranslatableMessage
    {
        $form = $assembly->getForm();
        if ($form === AssemblyForm::Hybrid && !$parameters->hybridAllowed) {
            return new TranslatableMessage('association_admin_assemblies.refusal_hybrid');
        }
        $virtualEnabled = $parameters->virtualAllowed || $assembly->getOrganization()->getVirtualEnabledOn() !== null;
        if ($form === AssemblyForm::Virtual && !$virtualEnabled) {
            return new TranslatableMessage('association_admin_assemblies.refusal_virtual');
        }
        if ($form->isOnline() && trim((string) $assembly->getAccessInstructions()) === '') {
            return new TranslatableMessage('association_admin_assemblies.refusal_access_missing');
        }

        return null;
    }

    /**
     * @param list<int> $handoverIds
     * @return list<Recipient>
     */
    private function recipients(Assembly $assembly, Parameters $parameters, array $handoverIds): array
    {
        $handover = array_flip($handoverIds);
        $recipients = [];
        foreach ($this->register->current($assembly->getOrganization()) as $member) {
            $recipients[] = $this->recipient($member, $parameters->invitationChannel, isset($handover[(int) $member->getId()]));
        }

        return $recipients;
    }

    private function recipient(Member $member, InvitationChannel $rule, bool $handover): Recipient
    {
        $email = trim((string) $member->getEmail());
        if ($rule === InvitationChannel::TextForm && $email !== '' && !$this->blocklist->isBlocked($email)) {
            return new Recipient($member, DeliveryChannel::Email, $email);
        }
        $postal = $this->postalAddress($member);
        if ($postal !== null) {
            return new Recipient($member, DeliveryChannel::Letter, $postal);
        }

        return new Recipient($member, $handover ? DeliveryChannel::Handover : null, null);
    }

    /**
     * @param list<Recipient> $recipients
     */
    private function uses(array $recipients, DeliveryChannel $channel): bool
    {
        foreach ($recipients as $recipient) {
            if ($recipient->channel === $channel) {
                return true;
            }
        }

        return false;
    }

    private function dispatcherOffice(Assembly $assembly, User $actor): ?string
    {
        $member = $this->register->linkedMember($assembly->getOrganization(), $actor);
        if ($member === null) {
            return null;
        }
        foreach ($this->offices->termsOf($member) as $term) {
            if ($term->getOffice()->isBoard() && $this->offices->state($term)->isInOffice()) {
                return $term->getOffice()->getName();
            }
        }

        return null;
    }

    private function render(Assembly $assembly, Event $event): string
    {
        $locale = $assembly->getLocale();
        $location = $event->getLocation();
        $conveners = [];
        foreach ($this->offices->currentHolders($assembly->getOrganization()) as $term) {
            if ($term->getOffice()->isBoard()) {
                $conveners[] = ['office' => $term->getOffice()->getName(), 'name' => $term->getMember()->getDisplayName()];
            }
        }

        return $this->twig->render('@Association/assembly/convocation.html.twig', [
            'assembly' => $assembly,
            'locale' => $locale,
            'startsAt' => new Styles(DateStyle::Written, TimeStyle::H24)->format($event->getStart(), Kind::DateTime, $locale),
            'venue' => $location === null
                ? null
                : array_values(array_filter([
                    $location->getName(),
                    $location->getStreet(),
                    trim(sprintf('%s %s', (string) $location->getPostcode(), (string) $location->getCity())),
                ])),
            'conveners' => $conveners,
        ]);
    }
}
