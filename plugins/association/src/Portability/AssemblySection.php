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
use Plugin\Association\Entity\Convocation;
use Plugin\Association\Entity\Delivery;
use Plugin\Association\Entity\DeliveryChannel;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Kernel;
use Plugin\Association\Repository\AssemblyRepository;
use Plugin\Association\Repository\DeliveryRepository;
use Plugin\Association\Service\OrganizationService;
use Plugin\Association\Service\ScopePurger;

readonly class AssemblySection implements PluginSectionInterface
{
    public const string KEY = 'association_assemblies';
    public const string KIND_ASSEMBLIES = 'association_assemblies';
    public const string KIND_DELIVERIES = 'association_deliveries';

    public function __construct(
        private OrganizationService $organizations,
        private AssemblyRepository $assemblies,
        private DeliveryRepository $deliveries,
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
            'form' => $assembly->getForm()->value,
            'access_instructions' => $assembly->getAccessInstructions(),
            'locale' => $assembly->getLocale(),
            'state' => $assembly->getStoredState()->value,
            'cancelled_at' => $assembly->getCancelledAt()?->format(DateTimeInterface::ATOM),
            'created_at' => $assembly->getCreatedAt()->format(DateTimeInterface::ATOM),
            'agenda' => array_map(static fn(AgendaItem $item): array => [
                'position' => $item->getPosition(),
                'title' => $item->getTitle(),
                'description' => $item->getDescription(),
            ], $assembly->getAgenda()),
            'convocation' => $convocation === null
                ? null
                : [
                    'body' => $convocation->getBody(),
                    'checksum' => $convocation->getChecksum(),
                    'locale' => $convocation->getLocale(),
                    'meeting_starts_at' => $convocation->getMeetingStartsAt()->format(DateTimeInterface::ATOM),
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
        if ($existing !== null) {
            $context->mapRef(Assembly::class, $ref, $existing);
            $context->count(self::KIND_ASSEMBLIES, Outcome::Matched);

            return;
        }

        $convocationRow = is_array($row['convocation'] ?? null) ? $row['convocation'] : null;
        $isConvened = $state !== AssemblyState::Draft;
        if ($isConvened !== ($convocationRow !== null)) {
            $context->count(self::KIND_ASSEMBLIES, Outcome::Dropped);

            return;
        }

        $assembly = new Assembly($organization, (string) ($row['locale'] ?? 'en'), $createdAt);
        $assembly->setEvent($event);
        $assembly->setTitle($title);
        $assembly->setForm($form);
        $assembly->setAccessInstructions($this->text($row['access_instructions'] ?? null));
        foreach (is_array($row['agenda'] ?? null) ? array_filter($row['agenda'], is_array(...)) : [] as $item) {
            $assembly->addAgendaItem(
                new AgendaItem($assembly, (int) ($item['position'] ?? 0), (string) ($item['title'] ?? ''), $this->text($item['description'] ?? null)),
            );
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
            meetingStartsAt: $this->timestamp($row['meeting_starts_at'] ?? null),
            noticeDays: $noticeDays === null ? null : (int) $noticeDays,
            bylawsLabel: $this->text($row['bylaws_label'] ?? null),
            jurisdiction: (string) ($row['jurisdiction'] ?? ''),
            rulebookVersion: (string) ($row['rulebook_version'] ?? ''),
            dispatchedBy: null,
            dispatcherName: (string) ($row['dispatcher_name'] ?? ''),
            dispatcherOffice: $this->text($row['dispatcher_office'] ?? null),
            dispatchedAt: $this->timestamp($row['dispatched_at'] ?? null),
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

    private function timestamp(mixed $value): DateTimeImmutable
    {
        $date = is_string($value) ? DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, $value) : false;

        return $date === false ? new DateTimeImmutable() : $date;
    }
}
