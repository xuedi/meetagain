<?php declare(strict_types=1);

namespace App\Portability\Section;

use App\Entity\User;
use App\Portability\Circulation\StoredShelf;
use App\Portability\DataCategory;
use App\Portability\ImageWriterInterface;
use App\Portability\ImportContext;
use App\Portability\InstanceScopeBuilder;
use App\Portability\Outcome;
use App\Portability\PurgeContext;
use App\Portability\Scope;
use App\Portability\SectionInterface;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;
use Module\Circulation\Contract\CirculationInterface;
use Module\Circulation\Contract\CopyStatus;
use Module\Circulation\Contract\HandoverStatus;
use Module\Circulation\Contract\LedgerEntryType;
use Module\Circulation\Contract\PortableCopy;
use Module\Circulation\Contract\PortableHandover;
use Module\Circulation\Contract\PortableLedgerEntry;
use Module\Circulation\Contract\PortableRequest;
use Module\Circulation\Contract\PortableShelf;
use Module\Circulation\Contract\RequestStatus;
use Override;

readonly class CirculationSection implements SectionInterface
{
    public const string KIND_COPIES = 'circulation_copies';
    public const string KIND_REQUESTS = 'circulation_requests';
    public const string KIND_HANDOVERS = 'circulation_handovers';
    public const string KIND_LEDGER = 'circulation_ledger';

    private const string PAYLOAD_HANDOVER = 'handoverId';

    public function __construct(
        private EntityManagerInterface $em,
        private CirculationInterface $circulation,
        private InstanceScopeBuilder $instanceScope,
    ) {}

    #[Override]
    public function getKey(): string
    {
        return 'circulation';
    }

    #[Override]
    public function getOrder(): int
    {
        return 75;
    }

    /**
     * @return list<int>
     */
    public function exportedHandoverIds(Scope $scope): array
    {
        return array_keys($this->scoped($scope)['handovers']);
    }

    #[Override]
    public function export(Scope $scope, ImageWriterInterface $images): array
    {
        $shelf = $this->scoped($scope);
        ['copies' => $copies, 'requests' => $requests, 'handovers' => $handovers, 'ledger' => $ledger] = $shelf;

        if ($copies === [] && $requests === [] && $handovers === [] && $ledger === []) {
            return [];
        }

        $users = $this->usersById($shelf);
        $copyList = array_values($copies);
        $requestList = array_values($requests);
        $handoverList = array_values($handovers);

        return [
            'copies' => array_map(fn(PortableCopy $copy): array => $this->copyRow($copy, $scope, $users), $copyList),
            'requests' => array_map(fn(PortableRequest $request): array => $this->requestRow($request, $copies, $users), $requestList),
            'handovers' => array_map(fn(PortableHandover $handover): array => $this->handoverRow($handover, $scope, $requests, $users), $handoverList),
            'ledger' => array_map(fn(PortableLedgerEntry $entry): array => $this->ledgerRow($entry, $copies, $handovers, $users), $ledger),
        ];
    }

    #[Override]
    public function import(array $rows, ImportContext $context): void
    {
        $stored = $this->stored($rows);

        $copies = [];
        $matchedCopies = [];
        foreach ($this->rowsOf($rows, 'copies') as $row) {
            $copy = $this->importCopy($row, $context);
            if ($copy === null) {
                continue;
            }

            $storedId = $stored->copyId($copy);
            if ($storedId !== null) {
                $matchedCopies[$copy->ref] = $storedId;
                $context->count(self::KIND_COPIES, Outcome::Matched);
                continue;
            }

            if ($this->namesMatchedUser($context, $row['donated_by_email'] ?? null, $row['holder_email'] ?? null)) {
                $context->count(self::KIND_COPIES, Outcome::Withheld);
                continue;
            }

            $copies[$copy->ref] = $copy;
            $context->count(self::KIND_COPIES, Outcome::Created);
        }

        $requests = [];
        foreach ($this->rowsOf($rows, 'requests') as $row) {
            $request = $this->importRequest($row, $copies, $context);
            if ($request === null) {
                continue;
            }

            if ($stored->hasRequest($request)) {
                $context->count(self::KIND_REQUESTS, Outcome::Matched);
                continue;
            }

            if ($this->namesMatchedUser($context, $row['email'] ?? null)) {
                $context->count(self::KIND_REQUESTS, Outcome::Withheld);
                continue;
            }

            $requests[$request->ref] = $request;
            $context->count(self::KIND_REQUESTS, Outcome::Created);
        }

        $handovers = [];
        $matchedHandovers = [];
        foreach ($this->rowsOf($rows, 'handovers') as $row) {
            $matchedCopyId = $this->knownId($row['copy_ref'] ?? null, $matchedCopies);
            if ($matchedCopyId !== null) {
                $storedId = $stored->handoverId($matchedCopyId, $this->userId($row['to_email'] ?? null, $context), $this->dateAt($row, 'opened_at'));
                if ($storedId !== null) {
                    $matchedHandovers[(int) ($row['ref'] ?? 0)] = $storedId;
                }
                $context->count(self::KIND_HANDOVERS, $storedId === null ? Outcome::Dropped : Outcome::Matched);
                continue;
            }

            $handover = $this->importHandover($row, $copies, $requests, $context);
            if ($handover !== null) {
                $handovers[$handover->ref] = $handover;
            }
        }

        $ledger = [];
        foreach ($this->rowsOf($rows, 'ledger') as $row) {
            $entry = $this->importLedgerEntry($row, $copies, $stored, $context);
            if ($entry !== null) {
                $ledger[] = $entry;
            }
        }

        $handoverIds = $this->circulation->restore(new PortableShelf(array_values($copies), array_values($requests), array_values($handovers), $ledger));
        $context->mapIds(CirculationInterface::COMMENT_TARGET, $handoverIds + $matchedHandovers);
    }

    #[Override]
    public function purge(PurgeContext $context): void
    {
        $contexts = array_keys($this->instanceScope->circulationContexts());
        $this->circulation->purge(array_map(strval(...), $contexts));
    }

    /**
     * @param array<array-key, mixed> $rows
     */
    private function stored(array $rows): StoredShelf
    {
        $contexts = [];
        foreach (['copies', 'requests', 'ledger'] as $block) {
            foreach ($this->rowsOf($rows, $block) as $row) {
                $itemType = (string) ($row['item_type'] ?? '');
                if ($itemType !== '') {
                    $contexts[$itemType] ??= $this->circulation->contextFor($itemType);
                }
            }
        }

        if ($contexts === []) {
            return new StoredShelf();
        }

        $uniqueContexts = array_values(array_unique($contexts));

        return new StoredShelf($this->circulation->export($uniqueContexts));
    }

    /**
     * @param array<int, int> $known
     */
    private function knownId(mixed $ref, array $known): ?int
    {
        return is_int($ref) || is_string($ref) ? $known[(int) $ref] ?? null : null;
    }

    /**
     * @return array{copies: array<int, PortableCopy>, requests: array<int, PortableRequest>, handovers: array<int, PortableHandover>, ledger: list<PortableLedgerEntry>}
     */
    private function scoped(Scope $scope): array
    {
        if ($scope->circulationContexts === []) {
            return ['copies' => [], 'requests' => [], 'handovers' => [], 'ledger' => []];
        }

        $contexts = array_keys($scope->circulationContexts);
        $shelf = $this->circulation->export(array_map(strval(...), $contexts));

        $copies = [];
        foreach ($shelf->copies as $copy) {
            if ($this->inScope($scope, $copy->itemType, $copy->itemId)) {
                $copies[$copy->ref] = $copy;
            }
        }

        $requests = [];
        foreach ($shelf->requests as $request) {
            if ($this->inScope($scope, $request->itemType, $request->itemId) && $scope->grantsId($request->userId, DataCategory::Collections)) {
                $requests[$request->ref] = $request;
            }
        }

        $handovers = [];
        foreach ($shelf->handovers as $handover) {
            $copyExported = isset($copies[$handover->copyRef]);
            $receiverGranted = $scope->grantsId($handover->toUserId, DataCategory::Collections);
            $giverGranted = $handover->fromUserId === null || $scope->grantsId($handover->fromUserId, DataCategory::Collections);
            if ($copyExported && $receiverGranted && $giverGranted) {
                $handovers[$handover->ref] = $handover;
            }
        }

        $ledger = [];
        foreach ($shelf->ledger as $entry) {
            $namesDroppedMember = false;
            foreach ([$entry->fromUserId, $entry->toUserId, $entry->actorUserId] as $userId) {
                if ($userId !== null && !$scope->grantsId($userId, DataCategory::Collections)) {
                    $namesDroppedMember = true;
                    break;
                }
            }
            if ($this->inScope($scope, $entry->itemType, $entry->itemId) && !$namesDroppedMember) {
                $ledger[] = $entry;
            }
        }

        return ['copies' => $copies, 'requests' => $requests, 'handovers' => $handovers, 'ledger' => $ledger];
    }

    /**
     * @param array<int, User> $users
     * @return array<string, mixed>
     */
    private function copyRow(PortableCopy $copy, Scope $scope, array $users): array
    {
        return [
            'ref' => $copy->ref,
            'item_type' => $copy->itemType,
            'item_ref' => $copy->itemId,
            'label' => $copy->label,
            'donated_by_email' => $scope->grantsId($copy->donatedByUserId, DataCategory::Collections) ? $this->emailOf($copy->donatedByUserId, $users) : null,
            'donated_at' => $copy->donatedAt->format(DateTimeInterface::ATOM),
            'holder_email' => $copy->holderUserId === null ? null : $scope->creditEmail($users[$copy->holderUserId] ?? null, DataCategory::Collections),
            'held_since' => $copy->heldSince?->format(DateTimeInterface::ATOM),
            'status' => $copy->status->value,
            'finished_at' => $copy->finishedAt?->format(DateTimeInterface::ATOM),
        ];
    }

    /**
     * @param array<int, PortableCopy> $copies
     * @param array<int, User> $users
     * @return array<string, mixed>
     */
    private function requestRow(PortableRequest $request, array $copies, array $users): array
    {
        $offeredCopyRef = $request->offeredCopyRef;

        return [
            'ref' => $request->ref,
            'item_type' => $request->itemType,
            'item_ref' => $request->itemId,
            'email' => $this->emailOf($request->userId, $users),
            'requested_at' => $request->requestedAt->format(DateTimeInterface::ATOM),
            'status' => $request->status->value,
            'offered_copy_ref' => $offeredCopyRef !== null && isset($copies[$offeredCopyRef]) ? $offeredCopyRef : null,
            'offered_at' => $request->offeredAt?->format(DateTimeInterface::ATOM),
        ];
    }

    /**
     * @param array<int, PortableRequest> $requests
     * @param array<int, User> $users
     * @return array<string, mixed>
     */
    private function handoverRow(PortableHandover $handover, Scope $scope, array $requests, array $users): array
    {
        $requestRef = $handover->requestRef;
        $cancelledBy = $handover->cancelledByUserId;

        return [
            'ref' => $handover->ref,
            'copy_ref' => $handover->copyRef,
            'from_email' => $this->emailOf($handover->fromUserId, $users),
            'to_email' => $this->emailOf($handover->toUserId, $users),
            'request_ref' => $requestRef !== null && isset($requests[$requestRef]) ? $requestRef : null,
            'opened_at' => $handover->openedAt->format(DateTimeInterface::ATOM),
            'from_confirmed_at' => $handover->fromConfirmedAt?->format(DateTimeInterface::ATOM),
            'to_confirmed_at' => $handover->toConfirmedAt?->format(DateTimeInterface::ATOM),
            'completed_at' => $handover->completedAt?->format(DateTimeInterface::ATOM),
            'cancelled_at' => $handover->cancelledAt?->format(DateTimeInterface::ATOM),
            'cancelled_by_email' => $scope->grantsId($cancelledBy, DataCategory::Collections) ? $this->emailOf($cancelledBy, $users) : null,
            'status' => $handover->status->value,
        ];
    }

    /**
     * @param array<int, PortableCopy> $copies
     * @param array<int, PortableHandover> $handovers
     * @param array<int, User> $users
     * @return array<string, mixed>
     */
    private function ledgerRow(PortableLedgerEntry $entry, array $copies, array $handovers, array $users): array
    {
        $copyRef = $entry->copyRef;
        $handoverRef = $entry->handoverRef;

        return [
            'entry_type' => $entry->type->value,
            'item_type' => $entry->itemType,
            'item_ref' => $entry->itemId,
            'occurred_at' => $entry->occurredAt->format(DateTimeInterface::ATOM),
            'copy_ref' => $copyRef !== null && isset($copies[$copyRef]) ? $copyRef : null,
            'from_email' => $this->emailOf($entry->fromUserId, $users),
            'to_email' => $this->emailOf($entry->toUserId, $users),
            'actor_email' => $this->emailOf($entry->actorUserId, $users),
            'payload' => $handoverRef !== null && isset($handovers[$handoverRef])
                ? [self::PAYLOAD_HANDOVER => $handoverRef] + $entry->payload
                : $entry->payload,
        ];
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function importCopy(array $row, ImportContext $context): ?PortableCopy
    {
        $itemId = $this->itemId($row, self::KIND_COPIES, $context);
        if ($itemId === null) {
            return null;
        }

        $itemType = (string) ($row['item_type'] ?? '');
        $circulationContext = $this->circulation->contextFor($itemType);
        $donatedAt = $this->dateAt($row, 'donated_at') ?? new DateTimeImmutable();
        $status = CopyStatus::tryFrom((string) ($row['status'] ?? '')) ?? CopyStatus::Available;

        return new PortableCopy(
            ref: (int) ($row['ref'] ?? 0),
            context: $circulationContext,
            itemType: $itemType,
            itemId: $itemId,
            donatedAt: $donatedAt,
            status: $status,
            label: isset($row['label']) ? (string) $row['label'] : null,
            donatedByUserId: $this->userId($row['donated_by_email'] ?? null, $context),
            holderUserId: $this->userId($row['holder_email'] ?? null, $context),
            heldSince: $this->dateAt($row, 'held_since'),
            finishedAt: $this->dateAt($row, 'finished_at'),
        );
    }

    /**
     * @param array<array-key, mixed> $row
     * @param array<int, PortableCopy> $copies
     */
    private function importRequest(array $row, array $copies, ImportContext $context): ?PortableRequest
    {
        $itemId = $this->itemId($row, self::KIND_REQUESTS, $context);
        if ($itemId === null) {
            return null;
        }

        $userId = $this->userId($row['email'] ?? null, $context);
        if ($userId === null) {
            $context->count(self::KIND_REQUESTS, Outcome::Dropped);

            return null;
        }

        $itemType = (string) ($row['item_type'] ?? '');
        $circulationContext = $this->circulation->contextFor($itemType);
        $requestedAt = $this->dateAt($row, 'requested_at') ?? new DateTimeImmutable();
        $status = RequestStatus::tryFrom((string) ($row['status'] ?? '')) ?? RequestStatus::Waiting;

        return new PortableRequest(
            ref: (int) ($row['ref'] ?? 0),
            context: $circulationContext,
            itemType: $itemType,
            itemId: $itemId,
            userId: $userId,
            requestedAt: $requestedAt,
            status: $status,
            offeredCopyRef: $this->knownRef($row['offered_copy_ref'] ?? null, $copies),
            offeredAt: $this->dateAt($row, 'offered_at'),
        );
    }

    /**
     * @param array<array-key, mixed> $row
     * @param array<int, PortableCopy> $copies
     * @param array<int, PortableRequest> $requests
     */
    private function importHandover(array $row, array $copies, array $requests, ImportContext $context): ?PortableHandover
    {
        $copyRef = $this->knownRef($row['copy_ref'] ?? null, $copies);
        $receiverId = $this->userId($row['to_email'] ?? null, $context);
        $giverEmail = $row['from_email'] ?? null;
        $giverId = $this->userId($giverEmail, $context);

        $giverMissing = $giverEmail !== null && $giverId === null;
        if ($copyRef === null || $receiverId === null || $giverMissing) {
            $context->count(self::KIND_HANDOVERS, Outcome::Dropped);

            return null;
        }

        if ($this->namesMatchedUser($context, $row['to_email'] ?? null, $giverEmail, $row['cancelled_by_email'] ?? null)) {
            $context->count(self::KIND_HANDOVERS, Outcome::Withheld);

            return null;
        }

        $context->count(self::KIND_HANDOVERS, Outcome::Created);
        $openedAt = $this->dateAt($row, 'opened_at') ?? new DateTimeImmutable();
        $status = HandoverStatus::tryFrom((string) ($row['status'] ?? '')) ?? HandoverStatus::Open;

        return new PortableHandover(
            ref: (int) ($row['ref'] ?? 0),
            copyRef: $copyRef,
            toUserId: $receiverId,
            openedAt: $openedAt,
            status: $status,
            fromUserId: $giverId,
            requestRef: $this->knownRef($row['request_ref'] ?? null, $requests),
            fromConfirmedAt: $this->dateAt($row, 'from_confirmed_at'),
            toConfirmedAt: $this->dateAt($row, 'to_confirmed_at'),
            completedAt: $this->dateAt($row, 'completed_at'),
            cancelledAt: $this->dateAt($row, 'cancelled_at'),
            cancelledByUserId: $this->userId($row['cancelled_by_email'] ?? null, $context),
        );
    }

    /**
     * @param array<array-key, mixed> $row
     * @param array<int, PortableCopy> $copies
     */
    private function importLedgerEntry(array $row, array $copies, StoredShelf $stored, ImportContext $context): ?PortableLedgerEntry
    {
        $itemId = $this->itemId($row, self::KIND_LEDGER, $context);
        if ($itemId === null) {
            return null;
        }

        $entryType = LedgerEntryType::tryFrom((string) ($row['entry_type'] ?? ''));
        $occurredAt = $this->dateAt($row, 'occurred_at');
        $isStored =
            $entryType !== null && $occurredAt !== null && $stored->hasLedgerEntry($entryType, (string) ($row['item_type'] ?? ''), $itemId, $occurredAt);
        if ($isStored) {
            $context->count(self::KIND_LEDGER, Outcome::Matched);

            return null;
        }

        $archivedCopyRef = $row['copy_ref'] ?? null;
        $copyRef = $this->knownRef($archivedCopyRef, $copies);
        $emails = ['from' => $row['from_email'] ?? null, 'to' => $row['to_email'] ?? null, 'actor' => $row['actor_email'] ?? null];
        $userIds = array_map(fn(mixed $email): ?int => $this->userId($email, $context), $emails);

        $copyMissing = $archivedCopyRef !== null && $copyRef === null;
        $userMissing = false;
        foreach ($emails as $role => $email) {
            if ($email !== null && $userIds[$role] === null) {
                $userMissing = true;
                break;
            }
        }
        if ($entryType === null || $copyMissing || $userMissing) {
            $context->count(self::KIND_LEDGER, Outcome::Dropped);

            return null;
        }

        if ($this->namesMatchedUser($context, ...array_values($emails))) {
            $context->count(self::KIND_LEDGER, Outcome::Withheld);

            return null;
        }

        $payload = [];
        foreach (is_array($row['payload'] ?? null) ? $row['payload'] : [] as $key => $value) {
            $payload[(string) $key] = $value;
        }

        $handoverRef = $payload[self::PAYLOAD_HANDOVER] ?? null;
        unset($payload[self::PAYLOAD_HANDOVER]);

        $itemType = (string) ($row['item_type'] ?? '');
        $context->count(self::KIND_LEDGER, Outcome::Created);
        $circulationContext = $this->circulation->contextFor($itemType);
        $handoverRefId = is_int($handoverRef) || is_string($handoverRef) ? (int) $handoverRef : null;

        return new PortableLedgerEntry(
            type: $entryType,
            context: $circulationContext,
            itemType: $itemType,
            itemId: $itemId,
            occurredAt: $occurredAt ?? new DateTimeImmutable(),
            copyRef: $copyRef,
            fromUserId: $userIds['from'],
            toUserId: $userIds['to'],
            actorUserId: $userIds['actor'],
            handoverRef: $handoverRefId,
            payload: $payload,
        );
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function itemId(array $row, string $kind, ImportContext $context): ?int
    {
        $itemType = (string) ($row['item_type'] ?? '');
        if (!$context->knowsItemType($itemType)) {
            $context->count($kind, Outcome::Skipped);

            return null;
        }

        $itemId = $context->resolveItem($itemType, $row['item_ref'] ?? null);
        if ($itemId === null) {
            $context->count($kind, Outcome::Dropped);
        }

        return $itemId;
    }

    /**
     * @param array{copies: array<int, PortableCopy>, requests: array<int, PortableRequest>, handovers: array<int, PortableHandover>, ledger: list<PortableLedgerEntry>} $shelf
     * @return array<int, User>
     */
    private function usersById(array $shelf): array
    {
        $userIds = [];
        foreach ($shelf['copies'] as $copy) {
            $userIds[] = $copy->donatedByUserId;
            $userIds[] = $copy->holderUserId;
        }

        foreach ($shelf['requests'] as $request) {
            $userIds[] = $request->userId;
        }

        foreach ($shelf['handovers'] as $handover) {
            array_push($userIds, $handover->fromUserId, $handover->toUserId, $handover->cancelledByUserId);
        }

        foreach ($shelf['ledger'] as $entry) {
            array_push($userIds, $entry->fromUserId, $entry->toUserId, $entry->actorUserId);
        }

        $userIds = array_filter($userIds, static fn(?int $userId): bool => $userId !== null);
        $userIds = array_values(array_unique($userIds));
        if ($userIds === []) {
            return [];
        }

        $users = [];
        foreach ($this->em->getRepository(User::class)->findBy(['id' => $userIds]) as $user) {
            $users[(int) $user->getId()] = $user;
        }

        return $users;
    }

    /**
     * @param array<int, User> $users
     */
    private function emailOf(?int $userId, array $users): ?string
    {
        return $userId === null ? null : ($users[$userId] ?? null)?->getEmail();
    }

    private function namesMatchedUser(ImportContext $context, mixed ...$emails): bool
    {
        foreach ($emails as $email) {
            if ($context->namesMatchedUser($email)) {
                return true;
            }
        }

        return false;
    }

    private function userId(mixed $email, ImportContext $context): ?int
    {
        return $context->resolveRef(User::class, $email)?->getId();
    }

    /**
     * @param array<int, object> $known
     */
    private function knownRef(mixed $ref, array $known): ?int
    {
        if ((is_int($ref) || is_string($ref)) && isset($known[(int) $ref])) {
            return (int) $ref;
        }

        return null;
    }

    /**
     * @param array<array-key, mixed> $rows
     * @return list<array<array-key, mixed>>
     */
    private function rowsOf(array $rows, string $key): array
    {
        $block = $rows[$key] ?? null;
        if (!is_array($block)) {
            return [];
        }

        $arrays = array_filter($block, is_array(...));

        return array_values($arrays);
    }

    private function inScope(Scope $scope, string $itemType, int $itemId): bool
    {
        return in_array($itemId, $scope->itemIds[$itemType] ?? [], true);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function dateAt(array $row, string $key): ?DateTimeImmutable
    {
        return $this->date($row[$key] ?? null);
    }

    private function date(mixed $value): ?DateTimeImmutable
    {
        return is_string($value) && $value !== '' ? new DateTimeImmutable($value) : null;
    }
}
