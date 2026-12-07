<?php declare(strict_types=1);

namespace Plugin\Association\Portability;

use App\Portability\ImportContext;
use App\Portability\Outcome;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Entity\AgendaItem;
use Plugin\Association\Entity\Assembly;
use Plugin\Association\Entity\Assent;
use Plugin\Association\Entity\Candidate;
use Plugin\Association\Entity\Cast;
use Plugin\Association\Entity\Choice;
use Plugin\Association\Entity\DeliveryChannel;
use Plugin\Association\Entity\Elector;
use Plugin\Association\Entity\Exclusion;
use Plugin\Association\Entity\Meeting;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Office;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\Presence;
use Plugin\Association\Entity\Resolution;
use Plugin\Association\Entity\ResolutionKind;
use Plugin\Association\Entity\ResolutionOutcome;
use Plugin\Association\Entity\ResolutionState;
use Plugin\Association\Entity\Term;
use Plugin\Association\Jurisdiction\Majority;
use Plugin\Association\Repository\CastRepository;
use Plugin\Association\Repository\MeetingRepository;

readonly class MeetingRecords
{
    public const string KIND_MEETINGS = 'association_meetings';

    public function __construct(
        private MeetingRepository $meetings,
        private CastRepository $casts,
        private MinutesRecords $minutesRecords,
        private EntityManagerInterface $em,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function export(Organization $organization): array
    {
        return array_map($this->row(...), $this->meetings->findForOrganization($organization));
    }

    /**
     * @param list<array<array-key, mixed>> $rows
     */
    public function import(array $rows, ImportContext $context): void
    {
        foreach ($rows as $row) {
            $this->importOne($row, $context);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Meeting $meeting): array
    {
        $casts = [];
        foreach ($this->casts->findForMeeting($meeting) as $cast) {
            $casts[(int) $cast->getResolution()->getId()][] = $this->castRow($cast);
        }

        return [
            'assembly_ref' => $meeting->getAssembly()->getId(),
            'opened_at' => $meeting->getOpenedAt()->format(DateTimeInterface::ATOM),
            'closed_at' => $meeting->getClosedAt()?->format(DateTimeInterface::ATOM),
            'chair_ref' => $meeting->getChair()?->getId(),
            'chair_name' => $meeting->getChairName(),
            'minute_taker_ref' => $meeting->getMinuteTaker()?->getId(),
            'minute_taker_name' => $meeting->getMinuteTakerName(),
            'bylaws_label' => $meeting->getBylawsLabel(),
            'jurisdiction' => $meeting->getJurisdiction(),
            'rulebook_version' => $meeting->getRulebookVersion(),
            'quorum_percent' => $meeting->getQuorumPercent(),
            'proxies_per_holder' => $meeting->getProxiesPerHolder(),
            'voters' => array_map($this->voterRow(...), $meeting->getVoters()),
            'resolutions' => array_map(fn(Resolution $resolution): array => $this->resolutionRow($resolution, $casts), $meeting->getResolutions()),
            'minutes' => array_map($this->minutesRecords->row(...), $meeting->getMinutes()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function voterRow(Elector $voter): array
    {
        return [
            'ref' => $voter->getId(),
            'member_ref' => $voter->getMember()?->getId(),
            'name' => $voter->getName(),
            'member_number' => $voter->getMemberNumber(),
            'presence' => $voter->getPresence()->value,
            'checked_in_at' => $voter->getCheckedInAt()?->format(DateTimeInterface::ATOM),
            'checked_out_at' => $voter->getCheckedOutAt()?->format(DateTimeInterface::ATOM),
            'proxy_holder_ref' => $voter->getProxyHolder()?->getId(),
            'proxy_received_at' => $voter->getProxyReceivedOn()?->format(DateTimeInterface::ATOM),
        ];
    }

    /**
     * @param array<int, list<array<string, mixed>>> $casts resolution id => cast rows
     * @return array<string, mixed>
     */
    private function resolutionRow(Resolution $resolution, array $casts): array
    {
        return [
            'ref' => $resolution->getId(),
            'agenda_item_ref' => $resolution->getAgendaItem()->getId(),
            'kind' => $resolution->getKind()->value,
            'wording' => $resolution->getWording(),
            'secret' => $resolution->isSecret(),
            'position' => $resolution->getPosition(),
            'state' => $resolution->getState()->value,
            'outcome' => $resolution->getOutcome()?->value,
            'majority' => $resolution->getMajority()?->value,
            'weight_present' => $resolution->getWeightPresent(),
            'room' => [$resolution->getRoomYes(), $resolution->getRoomNo(), $resolution->getRoomAbstain()],
            'online' => [$resolution->getOnlineYes(), $resolution->getOnlineNo(), $resolution->getOnlineAbstain()],
            'opened_at' => $resolution->getOpenedAt()?->format(DateTimeInterface::ATOM),
            'closed_at' => $resolution->getClosedAt()?->format(DateTimeInterface::ATOM),
            'correction' => $resolution->getCorrection(),
            'office_ref' => $resolution->getOffice()?->getId(),
            'round' => $resolution->getRound(),
            'previous_ref' => $resolution->getPrevious()?->getId(),
            'register' => $resolution->getRegisterSequence() === null ? null : [$resolution->getRegisterYear(), $resolution->getRegisterSequence()],
            'candidates' => array_map($this->candidateRow(...), $resolution->getCandidates()),
            'assents' => array_map($this->assentRow(...), $resolution->getAssents()),
            'exclusions' => array_map(static fn(Exclusion $exclusion): array => [
                'voter_ref' => $exclusion->getVoter()->getId(),
                'reason' => $exclusion->getReason(),
                'created_at' => $exclusion->getCreatedAt()->format(DateTimeInterface::ATOM),
            ], $resolution->getExclusions()),
            'casts' => $casts[(int) $resolution->getId()] ?? [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function candidateRow(Candidate $candidate): array
    {
        return [
            'ref' => $candidate->getId(),
            'member_ref' => $candidate->getMember()?->getId(),
            'name' => $candidate->getName(),
            'room_votes' => $candidate->getRoomVotes(),
            'online_votes' => $candidate->getOnlineVotes(),
            'accepted_at' => $candidate->getAcceptedOn()?->format(DateTimeInterface::ATOM),
            'refused_at' => $candidate->getRefusedOn()?->format(DateTimeInterface::ATOM),
            'elected' => $candidate->isElected(),
            'term_ref' => $candidate->getTerm()?->getId(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function assentRow(Assent $assent): array
    {
        return [
            'voter_ref' => $assent->getVoter()->getId(),
            'received_at' => $assent->getReceivedOn()->format(DateTimeInterface::ATOM),
            'recorded_at' => $assent->getRecordedAt()->format(DateTimeInterface::ATOM),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function castRow(Cast $cast): array
    {
        return [
            'voter_ref' => $cast->getVoter()->getId(),
            'choice' => $cast->getChoice()?->value,
            'candidate_ref' => $cast->getCandidate()?->getId(),
            'weight' => $cast->getWeight(),
            'cast_at' => $cast->getCastAt()->format(DateTimeInterface::ATOM),
            'received_via' => $cast->getReceivedVia()?->value,
            'received_at' => $cast->getReceivedOn()?->format(DateTimeInterface::ATOM),
            'document_checksum' => $cast->getDocumentChecksum(),
        ];
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function importOne(array $row, ImportContext $context): void
    {
        $assembly = $context->resolveRef(Assembly::class, $row['assembly_ref'] ?? null);
        $chairName = (string) ($row['chair_name'] ?? '');
        if (!$assembly instanceof Assembly || $assembly->getConvocation() === null || $chairName === '') {
            $context->count(self::KIND_MEETINGS, Outcome::Dropped);

            return;
        }
        if ($assembly->getMeeting() !== null) {
            $context->count(self::KIND_MEETINGS, Outcome::Matched);

            return;
        }

        $chair = $context->resolveRef(Member::class, $row['chair_ref'] ?? null);
        $minuteTaker = $context->resolveRef(Member::class, $row['minute_taker_ref'] ?? null);
        $quorum = $row['quorum_percent'] ?? null;
        $proxies = $row['proxies_per_holder'] ?? null;
        $meeting = new Meeting(
            assembly: $assembly,
            openedAt: $this->timestamp($row['opened_at'] ?? null),
            openedBy: null,
            chair: $chair instanceof Member ? $chair : null,
            chairName: $chairName,
            minuteTaker: $minuteTaker instanceof Member ? $minuteTaker : null,
            minuteTakerName: $this->text($row['minute_taker_name'] ?? null),
            bylawsLabel: $this->text($row['bylaws_label'] ?? null),
            jurisdiction: (string) ($row['jurisdiction'] ?? ''),
            rulebookVersion: (string) ($row['rulebook_version'] ?? ''),
            quorumPercent: $quorum === null ? null : (int) $quorum,
            proxiesPerHolder: $proxies === null ? null : (int) $proxies,
        );
        $closedAt = $row['closed_at'] ?? null;
        if (is_string($closedAt) && $closedAt !== '') {
            $meeting->close($this->timestamp($closedAt));
        }
        $voters = $this->importVoters($meeting, is_array($row['voters'] ?? null) ? array_values(array_filter($row['voters'], is_array(...))) : [], $context);
        $resolutions = [];
        foreach (is_array($row['resolutions'] ?? null) ? array_values(array_filter($row['resolutions'], is_array(...))) : [] as $resolutionRow) {
            $resolution = $this->importResolution($meeting, $resolutionRow, $voters, $context);
            $ref = $resolutionRow['ref'] ?? null;
            if ($resolution !== null && (is_int($ref) || is_string($ref))) {
                $resolutions[(string) $ref] = [$resolution, $resolutionRow['previous_ref'] ?? null];
            }
        }
        foreach ($resolutions as [$resolution, $previousRef]) {
            $resolution->restorePrevious(isset($resolutions[(string) $previousRef]) ? $resolutions[(string) $previousRef][0] : null);
        }
        $this->minutesRecords->import($meeting, is_array($row['minutes'] ?? null) ? array_values(array_filter($row['minutes'], is_array(...))) : [], $context);

        $this->em->persist($meeting);
        $context->count(self::KIND_MEETINGS, Outcome::Created);
    }

    /**
     * @param list<array<array-key, mixed>> $rows
     * @return array<string, Elector> voter ref => voter
     */
    private function importVoters(Meeting $meeting, array $rows, ImportContext $context): array
    {
        $voters = [];
        $holders = [];
        foreach ($rows as $row) {
            $member = $context->resolveRef(Member::class, $row['member_ref'] ?? null);
            $voter = new Elector($meeting, $member instanceof Member ? $member : null, (string) ($row['name'] ?? ''), (int) ($row['member_number'] ?? 0));
            $voter->restorePresence(
                Presence::tryFrom((string) ($row['presence'] ?? '')) ?? Presence::Absent,
                $this->optionalTimestamp($row['checked_in_at'] ?? null),
                $this->optionalTimestamp($row['checked_out_at'] ?? null),
            );
            $meeting->addVoter($voter);
            $voters[(string) ($row['ref'] ?? '')] = $voter;
            $holders[] = [$voter, $row['proxy_holder_ref'] ?? null, $row['proxy_received_at'] ?? null];
        }
        foreach ($holders as [$voter, $holderRef, $receivedAt]) {
            $holder = $voters[(string) $holderRef] ?? null;
            if ($holder !== null) {
                $voter->grantProxy($holder, $this->optionalTimestamp($receivedAt));
            }
        }

        return $voters;
    }

    /**
     * @param array<array-key, mixed> $row
     * @param array<string, Elector> $voters
     */
    private function importResolution(Meeting $meeting, array $row, array $voters, ImportContext $context): ?Resolution
    {
        $item = $context->resolveRef(AgendaItem::class, $row['agenda_item_ref'] ?? null);
        $kind = ResolutionKind::tryFrom((string) ($row['kind'] ?? ''));
        $state = ResolutionState::tryFrom((string) ($row['state'] ?? ''));
        $wording = (string) ($row['wording'] ?? '');
        if (!$item instanceof AgendaItem || $kind === null || $state === null || $wording === '') {
            return null;
        }

        $resolution = new Resolution($meeting, $item, $kind, $wording, (int) ($row['position'] ?? 0));
        $room = $this->counts($row['room'] ?? null);
        $resolution->countRoom(...$room);
        $weightPresent = $row['weight_present'] ?? null;
        $resolution->restore($state, ResolutionOutcome::tryFrom((string) ($row['outcome'] ?? '')), [
            'secret' => (bool) ($row['secret'] ?? false),
            'majority' => Majority::tryFrom((string) ($row['majority'] ?? '')),
            'weightPresent' => $weightPresent === null ? null : (int) $weightPresent,
            'online' => $this->counts($row['online'] ?? null),
            'openedAt' => $this->optionalTimestamp($row['opened_at'] ?? null),
            'closedAt' => $this->optionalTimestamp($row['closed_at'] ?? null),
            'correction' => $this->text($row['correction'] ?? null),
            'round' => max(1, (int) ($row['round'] ?? 1)),
        ]);
        $office = $context->resolveRef(Office::class, $row['office_ref'] ?? null);
        $resolution->setOffice($office instanceof Office ? $office : null);
        $register = is_array($row['register'] ?? null) ? array_values($row['register']) : [];
        if (is_int($register[0] ?? null) && is_int($register[1] ?? null)) {
            $resolution->enter($register[0], $register[1]);
        }

        $candidates = [];
        foreach (is_array($row['candidates'] ?? null) ? array_filter($row['candidates'], is_array(...)) : [] as $candidateRow) {
            $member = $context->resolveRef(Member::class, $candidateRow['member_ref'] ?? null);
            $candidate = new Candidate($resolution, $member instanceof Member ? $member : null, (string) ($candidateRow['name'] ?? ''));
            $candidate->setRoomVotes((int) ($candidateRow['room_votes'] ?? 0));
            $candidate->restore(
                (int) ($candidateRow['online_votes'] ?? 0),
                $this->optionalTimestamp($candidateRow['accepted_at'] ?? null),
                $this->optionalTimestamp($candidateRow['refused_at'] ?? null),
            );
            $candidate->elect((bool) ($candidateRow['elected'] ?? false));
            $term = $context->resolveRef(Term::class, $candidateRow['term_ref'] ?? null);
            if ($term instanceof Term) {
                $candidate->becomes($term);
            }
            $resolution->addCandidate($candidate);
            $candidates[(string) ($candidateRow['ref'] ?? '')] = $candidate;
        }
        foreach (is_array($row['assents'] ?? null) ? array_filter($row['assents'], is_array(...)) : [] as $assentRow) {
            $voter = $voters[(string) ($assentRow['voter_ref'] ?? '')] ?? null;
            if ($voter !== null) {
                $resolution->addAssent(
                    new Assent($resolution, $voter, $this->timestamp($assentRow['received_at'] ?? null), $this->timestamp($assentRow['recorded_at'] ?? null)),
                );
            }
        }
        foreach (is_array($row['exclusions'] ?? null) ? array_filter($row['exclusions'], is_array(...)) : [] as $exclusionRow) {
            $voter = $voters[(string) ($exclusionRow['voter_ref'] ?? '')] ?? null;
            if ($voter !== null) {
                $resolution->exclude(
                    new Exclusion($resolution, $voter, (string) ($exclusionRow['reason'] ?? ''), $this->timestamp($exclusionRow['created_at'] ?? null)),
                );
            }
        }
        foreach (is_array($row['casts'] ?? null) ? array_filter($row['casts'], is_array(...)) : [] as $castRow) {
            $voter = $voters[(string) ($castRow['voter_ref'] ?? '')] ?? null;
            if ($voter === null) {
                continue;
            }
            $candidate = $candidates[(string) ($castRow['candidate_ref'] ?? '')] ?? null;
            $choice = Choice::tryFrom((string) ($castRow['choice'] ?? ''));
            $cast = new Cast($resolution, $voter, $choice, $candidate, (int) ($castRow['weight'] ?? 1), $this->timestamp($castRow['cast_at'] ?? null));
            $cast->declare(
                DeliveryChannel::tryFrom((string) ($castRow['received_via'] ?? '')),
                $this->optionalTimestamp($castRow['received_at'] ?? null),
                null,
                $this->text($castRow['document_checksum'] ?? null),
            );
            $this->em->persist($cast);
        }
        $meeting->addResolution($resolution);

        return $resolution;
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private function counts(mixed $value): array
    {
        $counts = is_array($value) ? array_values($value) : [];

        return [(int) ($counts[0] ?? 0), (int) ($counts[1] ?? 0), (int) ($counts[2] ?? 0)];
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
