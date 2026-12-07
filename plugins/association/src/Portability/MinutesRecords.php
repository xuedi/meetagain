<?php declare(strict_types=1);

namespace Plugin\Association\Portability;

use App\Portability\ImportContext;
use App\Portability\Outcome;
use DateTimeImmutable;
use DateTimeInterface;
use Plugin\Association\Entity\Meeting;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Minutes;
use Plugin\Association\Entity\MinutesState;
use Plugin\Association\Entity\Signature;
use Plugin\Association\Entity\SignatureKind;
use Plugin\Association\Entity\SignatureRole;
use Plugin\Association\Jurisdiction\MinutesSigners;

readonly class MinutesRecords
{
    public const string KIND_MINUTES = 'association_minutes';

    /**
     * @param list<array<array-key, mixed>> $rows
     */
    public function import(Meeting $meeting, array $rows, ImportContext $context): void
    {
        $versions = [];
        foreach ($rows as $row) {
            $minutes = $this->importOne($meeting, $row, $versions[(string) ($row['supersedes_ref'] ?? '')] ?? null, $context);
            if ($minutes !== null) {
                $versions[(string) ($row['ref'] ?? '')] = $minutes;
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function row(Minutes $minutes): array
    {
        return [
            'ref' => $minutes->getId(),
            'version' => $minutes->getVersion(),
            'state' => $minutes->getState()->value,
            'notes' => $minutes->getNotes(),
            'signers' => $minutes->getSigners()->value,
            'body' => $minutes->getBody(),
            'checksum' => $minutes->getChecksum(),
            'locale' => $minutes->getLocale(),
            'bylaws_label' => $minutes->getBylawsLabel(),
            'jurisdiction' => $minutes->getJurisdiction(),
            'rulebook_version' => $minutes->getRulebookVersion(),
            'started_at' => $minutes->getStartedAt()->format(DateTimeInterface::ATOM),
            'submitted_at' => $minutes->getSubmittedAt()?->format(DateTimeInterface::ATOM),
            'frozen_at' => $minutes->getFrozenAt()?->format(DateTimeInterface::ATOM),
            'supersedes_ref' => $minutes->getSupersedes()?->getId(),
            'correction_reason' => $minutes->getCorrectionReason(),
            'signatures' => array_map(static fn(Signature $signature): array => [
                'role' => $signature->getRole()->value,
                'member_ref' => $signature->getMember()?->getId(),
                'name' => $signature->getName(),
                'kind' => $signature->getKind()->value,
                'signed_at' => $signature->getSignedOn()->format(DateTimeInterface::ATOM),
                'recorded_at' => $signature->getRecordedAt()->format(DateTimeInterface::ATOM),
                'checksum' => $signature->getChecksum(),
            ], $minutes->getSignatures()),
        ];
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function importOne(Meeting $meeting, array $row, ?Minutes $supersedes, ImportContext $context): ?Minutes
    {
        $state = MinutesState::tryFrom((string) ($row['state'] ?? ''));
        $body = $this->text($row['body'] ?? null);
        $tampered = $body !== null && !hash_equals((string) ($row['checksum'] ?? ''), hash('sha256', $body));
        if ($state === null || $tampered || $body === null && $state !== MinutesState::Draft) {
            $context->count(self::KIND_MINUTES, Outcome::Dropped);

            return null;
        }

        $minutes = new Minutes(
            $meeting,
            max(1, (int) ($row['version'] ?? 1)),
            MinutesSigners::tryFrom((string) ($row['signers'] ?? '')) ?? MinutesSigners::ChairAndMinuteTaker,
            null,
            $this->timestamp($row['started_at'] ?? null),
            $supersedes,
            $this->text($row['correction_reason'] ?? null),
        );
        $minutes->restore(
            state: $state,
            notes: is_array($row['notes'] ?? null) ? array_filter($row['notes'], is_string(...)) : [],
            body: $body,
            submittedAt: $this->optionalTimestamp($row['submitted_at'] ?? null),
            frozenAt: $this->optionalTimestamp($row['frozen_at'] ?? null),
            bylawsLabel: $this->text($row['bylaws_label'] ?? null),
            jurisdiction: (string) ($row['jurisdiction'] ?? $meeting->getJurisdiction()),
            rulebookVersion: (string) ($row['rulebook_version'] ?? $meeting->getRulebookVersion()),
            locale: (string) ($row['locale'] ?? $meeting->getAssembly()->getLocale()),
        );
        foreach (is_array($row['signatures'] ?? null) ? array_filter($row['signatures'], is_array(...)) : [] as $signatureRow) {
            $role = SignatureRole::tryFrom((string) ($signatureRow['role'] ?? ''));
            $kind = SignatureKind::tryFrom((string) ($signatureRow['kind'] ?? ''));
            if ($role === null || $kind === null) {
                continue;
            }
            $member = $context->resolveRef(Member::class, $signatureRow['member_ref'] ?? null);
            $member = $member instanceof Member ? $member : null;
            $minutes->restoreSignature(
                new Signature(
                    $minutes,
                    $role,
                    $member,
                    (string) ($signatureRow['name'] ?? ''),
                    $kind,
                    $kind === SignatureKind::Online ? $member?->getUser() : null,
                    $this->timestamp($signatureRow['signed_at'] ?? null),
                    $this->timestamp($signatureRow['recorded_at'] ?? null),
                    (string) ($signatureRow['checksum'] ?? ''),
                ),
            );
        }
        $context->count(self::KIND_MINUTES, Outcome::Created);

        return $minutes;
    }

    private function optionalTimestamp(mixed $value): ?DateTimeImmutable
    {
        return is_string($value) && $value !== '' ? $this->timestamp($value) : null;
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
