<?php declare(strict_types=1);

namespace Plugin\Association\Portability;

use App\Portability\ImportContext;
use App\Portability\Outcome;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Entity\Assembly;
use Plugin\Association\Entity\Demand;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\SupportChannel;
use Plugin\Association\Entity\Supporter;
use Plugin\Association\Repository\DemandRepository;

readonly class DemandRecords
{
    public const string KIND_DEMANDS = 'association_demands';

    public function __construct(
        private DemandRepository $demands,
        private EntityManagerInterface $em,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function export(Organization $organization): array
    {
        return array_map($this->row(...), array_reverse($this->demands->findForOrganization($organization)));
    }

    /**
     * @param list<array<array-key, mixed>> $rows
     */
    public function import(array $rows, Organization $organization, ImportContext $context): void
    {
        foreach ($rows as $row) {
            $this->importOne($row, $organization, $context);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Demand $demand): array
    {
        return [
            'purpose' => $demand->getPurpose(),
            'reasons' => $demand->getReasons(),
            'initiator_ref' => $demand->getInitiator()?->getId(),
            'initiator_name' => $demand->getInitiatorName(),
            'started_at' => $demand->getStartedOn()->format(DateTimeInterface::ATOM),
            'assembly_ref' => $demand->getAssembly()?->getId(),
            'refused_at' => $demand->getRefusedOn()?->format(DateTimeInterface::ATOM),
            'refusal_reason' => $demand->getRefusalReason(),
            'withdrawn_at' => $demand->getWithdrawnOn()?->format(DateTimeInterface::ATOM),
            'created_at' => $demand->getCreatedAt()->format(DateTimeInterface::ATOM),
            'supporters' => array_map(static fn(Supporter $supporter): array => [
                'member_ref' => $supporter->getMember()?->getId(),
                'name' => $supporter->getName(),
                'member_number' => $supporter->getMemberNumber(),
                'channel' => $supporter->getChannel()->value,
                'signed_at' => $supporter->getSignedOn()->format(DateTimeInterface::ATOM),
            ], $demand->getSupporters()),
        ];
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function importOne(array $row, Organization $organization, ImportContext $context): void
    {
        $purpose = (string) ($row['purpose'] ?? '');
        $reasons = (string) ($row['reasons'] ?? '');
        $startedOn = $this->optionalTimestamp($row['started_at'] ?? null);
        if ($purpose === '' || $reasons === '' || $startedOn === null) {
            $context->count(self::KIND_DEMANDS, Outcome::Dropped);

            return;
        }
        if ($this->match($organization, $purpose, $startedOn)) {
            $context->count(self::KIND_DEMANDS, Outcome::Matched);

            return;
        }

        $initiator = $context->resolveRef(Member::class, $row['initiator_ref'] ?? null);
        $demand = new Demand(
            $organization,
            $purpose,
            $reasons,
            $initiator instanceof Member ? $initiator : null,
            (string) ($row['initiator_name'] ?? ''),
            $startedOn,
            $this->optionalTimestamp($row['created_at'] ?? null) ?? $startedOn,
        );
        $assembly = $context->resolveRef(Assembly::class, $row['assembly_ref'] ?? null);
        $demand->link($assembly instanceof Assembly ? $assembly : null);
        $demand->restore(
            $this->optionalTimestamp($row['refused_at'] ?? null),
            $this->text($row['refusal_reason'] ?? null),
            $this->optionalTimestamp($row['withdrawn_at'] ?? null),
        );
        foreach (is_array($row['supporters'] ?? null) ? array_filter($row['supporters'], is_array(...)) : [] as $supporterRow) {
            $channel = SupportChannel::tryFrom((string) ($supporterRow['channel'] ?? ''));
            $signedOn = $this->optionalTimestamp($supporterRow['signed_at'] ?? null);
            if ($channel === null || $signedOn === null) {
                continue;
            }
            $member = $context->resolveRef(Member::class, $supporterRow['member_ref'] ?? null);
            $demand->addSupporter(
                new Supporter(
                    $demand,
                    $member instanceof Member ? $member : null,
                    (string) ($supporterRow['name'] ?? ''),
                    (int) ($supporterRow['member_number'] ?? 0),
                    $channel,
                    $signedOn,
                    null,
                ),
            );
        }
        $this->em->persist($demand);
        $context->count(self::KIND_DEMANDS, Outcome::Created);
    }

    private function match(Organization $organization, string $purpose, DateTimeImmutable $startedOn): bool
    {
        if ($organization->getId() === null) {
            return false;
        }
        foreach ($this->demands->findForOrganization($organization) as $demand) {
            if ($demand->getPurpose() === $purpose && $demand->getStartedOn()->format('Y-m-d') === $startedOn->format('Y-m-d')) {
                return true;
            }
        }

        return false;
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    private function optionalTimestamp(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value) || $value === '') {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, $value);

        return $date === false ? null : $date;
    }
}
