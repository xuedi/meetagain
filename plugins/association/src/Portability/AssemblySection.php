<?php declare(strict_types=1);

namespace Plugin\Association\Portability;

use App\Entity\Event;
use App\Portability\ImageWriterInterface;
use App\Portability\ImportContext;
use App\Portability\Outcome;
use App\Portability\PluginSectionInterface;
use App\Portability\PurgeContext;
use App\Portability\Scope;
use App\Publisher\PluginSettings\Resolver;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Plugin\Association\Entity\AgendaItem;
use Plugin\Association\Entity\Assembly;
use Plugin\Association\Entity\AssemblyForm;
use Plugin\Association\Entity\AssemblyState;
use Plugin\Association\Entity\Body;
use Plugin\Association\Entity\Convocation;
use Plugin\Association\Entity\Delivery;
use Plugin\Association\Entity\DeliveryChannel;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Motion;
use Plugin\Association\Entity\MotionChannel;
use Plugin\Association\Entity\MotionKind;
use Plugin\Association\Entity\MotionState;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\ResolutionKind;
use Plugin\Association\Kernel;
use Plugin\Association\Repository\AssemblyRepository;
use Plugin\Association\Repository\DeliveryRepository;
use Plugin\Association\Repository\MotionRepository;
use Plugin\Association\Service\OrganizationService;
use Plugin\Association\Service\ScopePurger;

readonly class AssemblySection implements PluginSectionInterface
{
    public const string KEY = 'association_assemblies';
    public const string KIND_ASSEMBLIES = 'association_assemblies';
    public const string KIND_DELIVERIES = 'association_deliveries';
    public const string KIND_MOTIONS = 'association_motions';

    public function __construct(
        private OrganizationService $organizations,
        private AssemblyRepository $assemblies,
        private DeliveryRepository $deliveries,
        private MotionRepository $motions,
        private MeetingRecords $meetingRecords,
        private DemandRecords $demandRecords,
        private ScopePurger $purger,
        private Resolver $resolver,
        private EntityManagerInterface $em,
    ) {}

    #[Override]
    public function getKey(): string
    {
        return self::KEY;
    }

    #[Override]
    public function getOrder(): int
    {
        return 110;
    }

    #[Override]
    public function getPluginKey(): string
    {
        return Kernel::KEY;
    }

    #[Override]
    public function getKindLabels(): array
    {
        return [
            self::KIND_ASSEMBLIES => 'association_portability.kind_assemblies',
            self::KIND_DELIVERIES => 'association_portability.kind_deliveries',
            self::KIND_MOTIONS => 'association_portability.kind_motions',
            MeetingRecords::KIND_MEETINGS => 'association_portability.kind_meetings',
            MinutesRecords::KIND_MINUTES => 'association_portability.kind_minutes',
            DemandRecords::KIND_DEMANDS => 'association_portability.kind_demands',
        ];
    }

    #[Override]
    public function export(Scope $scope, ImageWriterInterface $images): array
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return [];
        }

        $events = array_flip($scope->eventIds);

        return [
            'assemblies' => array_map(fn(Assembly $assembly): array => $this->assemblyRow(
                $assembly,
                $events,
            ), array_reverse($this->assemblies->findForOrganization($organization))),
            'deliveries' => array_map(static fn(Delivery $delivery): array => [
                'assembly_ref' => $delivery->getAssembly()->getId(),
                'member_ref' => $delivery->getMember()->getId(),
                'channel' => $delivery->getChannel()->value,
                'address' => $delivery->getAddress(),
                'delivered_at' => $delivery->getDeliveredOn()?->format(DateTimeInterface::ATOM),
                'note' => $delivery->getNote(),
                'created_at' => $delivery->getCreatedAt()->format(DateTimeInterface::ATOM),
            ], $this->deliveries->findForOrganization($organization)),
            'motions' => array_map($this->motionRow(...), array_reverse($this->motions->findForOrganization($organization))),
            'meetings' => $this->meetingRecords->export($organization),
            'demands' => $this->demandRecords->export($organization),
        ];
    }

    #[Override]
    public function import(array $rows, ImportContext $context): void
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return;
        }

        foreach ($this->rowsOf($rows, 'assemblies') as $row) {
            $this->importAssembly($row, $organization, $context);
        }
        foreach ($this->rowsOf($rows, 'deliveries') as $row) {
            $this->importDelivery($row, $context);
        }
        foreach ($this->rowsOf($rows, 'motions') as $row) {
            $this->importMotion($row, $organization, $context);
        }
        $this->meetingRecords->import($this->rowsOf($rows, 'meetings'), $context);
        $this->demandRecords->import($this->rowsOf($rows, 'demands'), $organization, $context);
    }

    #[Override]
    public function purge(PurgeContext $context): void
    {
        $this->purger->purgeAssemblies($this->resolver->resolveScopeId());
    }

    /**
     * @param array<int, int> $events event id => index
     * @return array<string, mixed>
     */
    private function assemblyRow(Assembly $assembly, array $events): array
    {
        $eventId = $assembly->getEvent()?->getId();
        $convocation = $assembly->getConvocation();

        return [
            'ref' => $assembly->getId(),
            'event_ref' => $eventId !== null && isset($events[$eventId]) ? $eventId : null,
            'title' => $assembly->getTitle(),
            'body' => $assembly->getBody()->value,
            'form' => $assembly->getForm()->value,
            'starts_at' => $assembly->getStartsAt()?->format(DateTimeInterface::ATOM),
            'place' => $assembly->getPlace(),
            'respond_by' => $assembly->getRespondBy()?->format(DateTimeInterface::ATOM),
            'circular_kind' => $assembly->getCircularKind()?->value,
            'circular_wording' => $assembly->getCircularWording(),
            'access_instructions' => $assembly->getAccessInstructions(),
            'locale' => $assembly->getLocale(),
            'state' => $assembly->getStoredState()->value,
            'cancelled_at' => $assembly->getCancelledAt()?->format(DateTimeInterface::ATOM),
            'created_at' => $assembly->getCreatedAt()->format(DateTimeInterface::ATOM),
            'agenda' => array_map(static fn(AgendaItem $item): array => [
                'ref' => $item->getId(),
                'position' => $item->getPosition(),
                'title' => $item->getTitle(),
                'description' => $item->getDescription(),
                'supplement' => $item->isSupplement(),
            ], $assembly->getAgenda()),
            'convocation' => $convocation === null
                ? null
                : [
                    'body' => $convocation->getBody(),
                    'checksum' => $convocation->getChecksum(),
                    'locale' => $convocation->getLocale(),
                    'meeting_starts_at' => $convocation->getMeetingStartsAt()?->format(DateTimeInterface::ATOM),
                    'respond_by' => $convocation->getRespondBy()?->format(DateTimeInterface::ATOM),
                    'notice_days' => $convocation->getNoticeDays(),
                    'bylaws_label' => $convocation->getBylawsLabel(),
                    'jurisdiction' => $convocation->getJurisdiction(),
                    'rulebook_version' => $convocation->getRulebookVersion(),
                    'dispatcher_name' => $convocation->getDispatcherName(),
                    'dispatcher_office' => $convocation->getDispatcherOffice(),
                    'dispatched_at' => $convocation->getDispatchedAt()->format(DateTimeInterface::ATOM),
                ],
        ];
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function importAssembly(array $row, Organization $organization, ImportContext $context): void
    {
        $ref = $row['ref'] ?? null;
        $title = (string) ($row['title'] ?? '');
        $form = AssemblyForm::tryFrom((string) ($row['form'] ?? ''));
        $state = AssemblyState::tryFrom((string) ($row['state'] ?? ''));
        if (!is_int($ref) && !is_string($ref) || $title === '' || $form === null || $state === null || $state === AssemblyState::Held) {
            $context->count(self::KIND_ASSEMBLIES, Outcome::Dropped);

            return;
        }

        $event = $context->resolveRef(Event::class, $row['event_ref'] ?? null);
        $event = $event instanceof Event ? $event : null;
        $createdAt = $this->timestamp($row['created_at'] ?? null);
        $existing = $this->match($organization, $event, $title, $createdAt);
        $agendaRows = is_array($row['agenda'] ?? null) ? array_values(array_filter($row['agenda'], is_array(...))) : [];
        if ($existing !== null) {
            $context->mapRef(Assembly::class, $ref, $existing);
            $this->mapAgendaByPosition($existing, $agendaRows, $context);
            $context->count(self::KIND_ASSEMBLIES, Outcome::Matched);

            return;
        }

        $convocationRow = is_array($row['convocation'] ?? null) ? $row['convocation'] : null;
        $isConvened = $state !== AssemblyState::Draft;
        if ($isConvened !== ($convocationRow !== null)) {
            $context->count(self::KIND_ASSEMBLIES, Outcome::Dropped);

            return;
        }

        $body = Body::tryFrom((string) ($row['body'] ?? '')) ?? Body::Members;
        $assembly = new Assembly($organization, (string) ($row['locale'] ?? 'en'), $createdAt, $body);
        $assembly->setEvent($event);
        $assembly->setTitle($title);
        $assembly->setForm($form);
        $assembly->setAccessInstructions($this->text($row['access_instructions'] ?? null));
        $assembly->setStartsAt($this->optionalTimestamp($row['starts_at'] ?? null));
        $assembly->setPlace($this->text($row['place'] ?? null));
        $assembly->setRespondBy($this->optionalTimestamp($row['respond_by'] ?? null));
        $assembly->setCircularKind(ResolutionKind::tryFrom((string) ($row['circular_kind'] ?? '')));
        $assembly->setCircularWording($this->text($row['circular_wording'] ?? null));
        foreach ($agendaRows as $itemRow) {
            $item = new AgendaItem(
                $assembly,
                (int) ($itemRow['position'] ?? 0),
                (string) ($itemRow['title'] ?? ''),
                $this->text($itemRow['description'] ?? null),
                (bool) ($itemRow['supplement'] ?? false),
            );
            $assembly->addAgendaItem($item);
            $itemRef = $itemRow['ref'] ?? null;
            if (is_int($itemRef) || is_string($itemRef)) {
                $context->mapRef(AgendaItem::class, $itemRef, $item);
            }
        }

        if ($convocationRow !== null) {
            $convocation = $this->convocation($assembly, $convocationRow);
            if ($convocation === null) {
                $context->count(self::KIND_ASSEMBLIES, Outcome::Dropped);

                return;
            }
            $this->em->persist($convocation);
            $assembly->convene($convocation);
        }
        if ($state === AssemblyState::Cancelled) {
            $assembly->cancel($this->timestamp($row['cancelled_at'] ?? null));
        }

        $this->em->persist($assembly);
        $context->mapRef(Assembly::class, $ref, $assembly);
        $context->count(self::KIND_ASSEMBLIES, Outcome::Created);
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function convocation(Assembly $assembly, array $row): ?Convocation
    {
        $body = (string) ($row['body'] ?? '');
        if ($body === '' || !hash_equals((string) ($row['checksum'] ?? ''), hash('sha256', $body))) {
            return null;
        }
        $noticeDays = $row['notice_days'] ?? null;

        return new Convocation(
            assembly: $assembly,
            body: $body,
            locale: (string) ($row['locale'] ?? $assembly->getLocale()),
            meetingStartsAt: $this->optionalTimestamp($row['meeting_starts_at'] ?? null),
            noticeDays: $noticeDays === null ? null : (int) $noticeDays,
            bylawsLabel: $this->text($row['bylaws_label'] ?? null),
            jurisdiction: (string) ($row['jurisdiction'] ?? ''),
            rulebookVersion: (string) ($row['rulebook_version'] ?? ''),
            dispatchedBy: null,
            dispatcherName: (string) ($row['dispatcher_name'] ?? ''),
            dispatcherOffice: $this->text($row['dispatcher_office'] ?? null),
            dispatchedAt: $this->timestamp($row['dispatched_at'] ?? null),
            respondBy: $this->optionalTimestamp($row['respond_by'] ?? null),
        );
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function importDelivery(array $row, ImportContext $context): void
    {
        $assembly = $context->resolveRef(Assembly::class, $row['assembly_ref'] ?? null);
        $member = $context->resolveRef(Member::class, $row['member_ref'] ?? null);
        $channel = DeliveryChannel::tryFrom((string) ($row['channel'] ?? ''));
        if (!$assembly instanceof Assembly || !$member instanceof Member || $channel === null) {
            $context->count(self::KIND_DELIVERIES, Outcome::Dropped);

            return;
        }

        if ($assembly->getId() !== null && $this->deliveries->findOneBy(['assembly' => $assembly, 'member' => $member]) !== null) {
            $context->count(self::KIND_DELIVERIES, Outcome::Matched);

            return;
        }

        $delivery = new Delivery($assembly, $member, $channel, $this->text($row['address'] ?? null), $this->timestamp($row['created_at'] ?? null));
        $deliveredAt = $row['delivered_at'] ?? null;
        if (is_string($deliveredAt) && $deliveredAt !== '') {
            $delivery->record($this->timestamp($deliveredAt), $this->text($row['note'] ?? null));
        }
        $this->em->persist($delivery);
        $context->count(self::KIND_DELIVERIES, Outcome::Created);
    }

    /**
     * @return array<string, mixed>
     */
    private function motionRow(Motion $motion): array
    {
        return [
            'ref' => $motion->getId(),
            'assembly_ref' => $motion->getAssembly()?->getId(),
            'member_ref' => $motion->getMember()->getId(),
            'agenda_item_ref' => $motion->getAgendaItem()?->getId(),
            'number' => $motion->getNumber(),
            'kind' => $motion->getKind()->value,
            'channel' => $motion->getChannel()->value,
            'urgent' => $motion->isUrgent(),
            'title' => $motion->getTitle(),
            'wording' => $motion->getWording(),
            'reasoning' => $motion->getReasoning(),
            'received_at' => $motion->getReceivedAt()->format(DateTimeInterface::ATOM),
            'state' => $motion->getState()->value,
            'decided_at' => $motion->getDecidedAt()?->format(DateTimeInterface::ATOM),
            'refusal_reason' => $motion->getRefusalReason(),
        ];
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function importMotion(array $row, Organization $organization, ImportContext $context): void
    {
        $member = $context->resolveRef(Member::class, $row['member_ref'] ?? null);
        $kind = MotionKind::tryFrom((string) ($row['kind'] ?? ''));
        $channel = MotionChannel::tryFrom((string) ($row['channel'] ?? ''));
        $state = MotionState::tryFrom((string) ($row['state'] ?? ''));
        $number = (int) ($row['number'] ?? 0);
        $title = (string) ($row['title'] ?? '');
        $wording = (string) ($row['wording'] ?? '');
        $valid = $kind !== null && $channel !== null && $state !== null && $number > 0;
        if (!$member instanceof Member || !$valid || $title === '' || $wording === '') {
            $context->count(self::KIND_MOTIONS, Outcome::Dropped);

            return;
        }
        if ($organization->getId() !== null && $this->motions->findOneBy(['organization' => $organization, 'number' => $number]) !== null) {
            $context->count(self::KIND_MOTIONS, Outcome::Matched);

            return;
        }

        $assembly = $context->resolveRef(Assembly::class, $row['assembly_ref'] ?? null);
        $assembly = $assembly instanceof Assembly ? $assembly : null;
        $motion = new Motion(
            $member,
            $assembly,
            $number,
            $kind,
            $channel,
            (bool) ($row['urgent'] ?? false),
            $title,
            $wording,
            $this->text($row['reasoning'] ?? null),
            $this->timestamp($row['received_at'] ?? null),
            null,
        );
        $this->restoreDecision($motion, $state, $row, $context);
        $this->em->persist($motion);
        $context->count(self::KIND_MOTIONS, Outcome::Created);
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function restoreDecision(Motion $motion, MotionState $state, array $row, ImportContext $context): void
    {
        $decidedAt = $this->timestamp($row['decided_at'] ?? null);
        $item = $context->resolveRef(AgendaItem::class, $row['agenda_item_ref'] ?? null);
        $assembly = $motion->getAssembly();
        if ($state === MotionState::Admitted && $item instanceof AgendaItem && $assembly !== null) {
            $motion->admit($assembly, $item, null, $decidedAt);
        }
        if ($state === MotionState::Refused) {
            $motion->refuse((string) ($row['refusal_reason'] ?? ''), null, $decidedAt);
        }
        if ($state === MotionState::Withdrawn) {
            $motion->withdraw(null, $decidedAt);
        }
    }

    /**
     * @param list<array<array-key, mixed>> $agendaRows
     */
    private function mapAgendaByPosition(Assembly $assembly, array $agendaRows, ImportContext $context): void
    {
        $byPosition = [];
        foreach ($assembly->getAgenda() as $item) {
            $byPosition[$item->getPosition()] = $item;
        }
        foreach ($agendaRows as $itemRow) {
            $itemRef = $itemRow['ref'] ?? null;
            $item = $byPosition[(int) ($itemRow['position'] ?? 0)] ?? null;
            if ($item !== null && (is_int($itemRef) || is_string($itemRef))) {
                $context->mapRef(AgendaItem::class, $itemRef, $item);
            }
        }
    }

    private function match(Organization $organization, ?Event $event, string $title, DateTimeImmutable $createdAt): ?Assembly
    {
        if ($organization->getId() === null) {
            return null;
        }
        if ($event !== null && $event->getId() !== null) {
            return $this->assemblies->findOneForEvent((int) $event->getId());
        }
        foreach ($this->assemblies->findForOrganization($organization) as $assembly) {
            if (
                $assembly->getTitle() === $title
                && $assembly->getCreatedAt()->format(DateTimeInterface::ATOM) === $createdAt->format(DateTimeInterface::ATOM)
            ) {
                return $assembly;
            }
        }

        return null;
    }

    /**
     * @param array<array-key, mixed> $rows
     * @return list<array<array-key, mixed>>
     */
    private function rowsOf(array $rows, string $key): array
    {
        $group = $rows[$key] ?? [];
        if (!is_array($group)) {
            return [];
        }
        $arrays = array_filter($group, is_array(...));

        return array_values($arrays);
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    private function optionalTimestamp(mixed $value): ?DateTimeImmutable
    {
        return is_string($value) && $value !== '' ? $this->timestamp($value) : null;
    }

    private function timestamp(mixed $value): DateTimeImmutable
    {
        $date = is_string($value) ? DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, $value) : false;

        return $date === false ? new DateTimeImmutable() : $date;
    }
}
