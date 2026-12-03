<?php declare(strict_types=1);

namespace Module\Proposal\Contract\Change;

interface ChangeInterface
{
    public const string BALLOT_PURPOSE = 'contribution.field';

    /**
     * Drops unchanged fields; null when nothing was left to propose, otherwise the new proposal id. A requested scope
     * the target does not offer is not stored.
     *
     * @param list<FieldChange> $changes
     */
    public function propose(string $targetType, int $targetId, int $proposerId, array $changes, ?string $reason = null, ?string $requestedScope = null): ?int;

    /** @return list<View> */
    public function pendingFor(string $targetType, int $targetId): array;

    /** @return list<int> */
    public function pendingTargetIds(string $targetType): array;

    public function countPending(string $targetType, ?int $targetId = null): int;

    public function find(int $id): ?View;

    public function removeForTarget(string $targetType, int $targetId): void;

    /** Deletes every proposal made in this place, whatever its status, notifying nobody. */
    public function removeForPlace(string $place): void;

    public function canReviewTarget(string $targetType, int $targetId, int $userId): bool;

    /**
     * @param list<string> $targetTypes
     * @return list<View>
     */
    public function exportPending(array $targetTypes): array;

    /**
     * Stores a pending proposal as given, without permission checks, validation or activity. Without a place, the
     * current one is captured.
     */
    public function restore(PortableChange $change): int;

    /** The id of a stored proposal with the same target, proposer and creation time, whatever its status. */
    public function findRestored(PortableChange $change): ?int;

    /**
     * Deletes every proposal on these target types, whatever its status.
     *
     * @param list<string> $targetTypes
     */
    public function purge(array $targetTypes): void;
}
