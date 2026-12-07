<?php declare(strict_types=1);

namespace Plugin\Association\Jurisdiction;

use Plugin\Association\Entity\ResolutionKind;
use Symfony\Component\Translation\TranslatableMessage;

final readonly class Parameters
{
    private const array DAYS_IN_MONTH = [1 => 31, 2 => 28, 3 => 31, 4 => 30, 5 => 31, 6 => 30, 7 => 31, 8 => 31, 9 => 30, 10 => 31, 11 => 30, 12 => 31];

    public function __construct(
        public int $noticeMonths,
        public bool $endOfBusinessYearOnly,
        public int $businessYearStartMonth,
        public int $businessYearStartDay,
        public Representation $representation,
        public int $jointSignatories,
        public bool $termHoldover,
        public ?int $assemblyNoticeDays = null,
        public InvitationChannel $invitationChannel = InvitationChannel::TextForm,
        public bool $hybridAllowed = true,
        public bool $virtualAllowed = false,
        public ?int $motionDeadlineDays = null,
        public bool $urgentMotionsAllowed = false,
        public ?int $quorumPercent = null,
        public Majority $majorityOrdinary = Majority::Simple,
        public Majority $majorityProcedural = Majority::Simple,
        public Majority $majorityBylaws = Majority::ThreeQuarters,
        public Majority $majorityPurpose = Majority::AllMembers,
        public Majority $majorityDissolution = Majority::ThreeQuarters,
        public ?int $proxiesPerHolder = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data, self $defaults): self
    {
        $noticeDays = $defaults->assemblyNoticeDays;
        if (array_key_exists('assembly_notice_days', $data)) {
            $stored = $data['assembly_notice_days'];
            $noticeDays = $stored === null ? null : (int) $stored;
        }
        $motionDays = $defaults->motionDeadlineDays;
        if (array_key_exists('motion_deadline_days', $data)) {
            $stored = $data['motion_deadline_days'];
            $motionDays = $stored === null ? null : (int) $stored;
        }
        $proxies = $defaults->proxiesPerHolder;
        if (array_key_exists('proxies_per_holder', $data)) {
            $stored = $data['proxies_per_holder'];
            $proxies = $stored === null ? null : (int) $stored;
        }
        $quorum = $defaults->quorumPercent;
        if (array_key_exists('quorum_percent', $data)) {
            $stored = $data['quorum_percent'];
            $quorum = $stored === null ? null : (int) $stored;
        }

        return new self(
            noticeMonths: (int) ($data['notice_months'] ?? $defaults->noticeMonths),
            endOfBusinessYearOnly: (bool) ($data['end_of_business_year_only'] ?? $defaults->endOfBusinessYearOnly),
            businessYearStartMonth: (int) ($data['business_year_start_month'] ?? $defaults->businessYearStartMonth),
            businessYearStartDay: (int) ($data['business_year_start_day'] ?? $defaults->businessYearStartDay),
            representation: Representation::tryFrom((string) ($data['representation'] ?? '')) ?? $defaults->representation,
            jointSignatories: (int) ($data['joint_signatories'] ?? $defaults->jointSignatories),
            termHoldover: (bool) ($data['term_holdover'] ?? $defaults->termHoldover),
            assemblyNoticeDays: $noticeDays,
            invitationChannel: InvitationChannel::tryFrom((string) ($data['invitation_channel'] ?? '')) ?? $defaults->invitationChannel,
            hybridAllowed: (bool) ($data['hybrid_allowed'] ?? $defaults->hybridAllowed),
            virtualAllowed: (bool) ($data['virtual_allowed'] ?? $defaults->virtualAllowed),
            motionDeadlineDays: $motionDays,
            urgentMotionsAllowed: (bool) ($data['urgent_motions_allowed'] ?? $defaults->urgentMotionsAllowed),
            quorumPercent: $quorum,
            majorityOrdinary: Majority::tryFrom((string) ($data['majority_ordinary'] ?? '')) ?? $defaults->majorityOrdinary,
            majorityProcedural: Majority::tryFrom((string) ($data['majority_procedural'] ?? '')) ?? $defaults->majorityProcedural,
            majorityBylaws: Majority::tryFrom((string) ($data['majority_bylaws'] ?? '')) ?? $defaults->majorityBylaws,
            majorityPurpose: Majority::tryFrom((string) ($data['majority_purpose'] ?? '')) ?? $defaults->majorityPurpose,
            majorityDissolution: Majority::tryFrom((string) ($data['majority_dissolution'] ?? '')) ?? $defaults->majorityDissolution,
            proxiesPerHolder: $proxies,
        );
    }

    /**
     * @return array{notice_months: int, end_of_business_year_only: bool, business_year_start_month: int, business_year_start_day: int, representation: string, joint_signatories: int, term_holdover: bool, assembly_notice_days: ?int, invitation_channel: string, hybrid_allowed: bool, virtual_allowed: bool, motion_deadline_days: ?int, urgent_motions_allowed: bool, quorum_percent: ?int, majority_ordinary: string, majority_procedural: string, majority_bylaws: string, majority_purpose: string, majority_dissolution: string, proxies_per_holder: ?int}
     */
    public function toArray(): array
    {
        return [
            'notice_months' => $this->noticeMonths,
            'end_of_business_year_only' => $this->endOfBusinessYearOnly,
            'business_year_start_month' => $this->businessYearStartMonth,
            'business_year_start_day' => $this->businessYearStartDay,
            'representation' => $this->representation->value,
            'joint_signatories' => $this->jointSignatories,
            'term_holdover' => $this->termHoldover,
            'assembly_notice_days' => $this->assemblyNoticeDays,
            'invitation_channel' => $this->invitationChannel->value,
            'hybrid_allowed' => $this->hybridAllowed,
            'virtual_allowed' => $this->virtualAllowed,
            'motion_deadline_days' => $this->motionDeadlineDays,
            'urgent_motions_allowed' => $this->urgentMotionsAllowed,
            'quorum_percent' => $this->quorumPercent,
            'majority_ordinary' => $this->majorityOrdinary->value,
            'majority_procedural' => $this->majorityProcedural->value,
            'majority_bylaws' => $this->majorityBylaws->value,
            'majority_purpose' => $this->majorityPurpose->value,
            'majority_dissolution' => $this->majorityDissolution->value,
            'proxies_per_holder' => $this->proxiesPerHolder,
        ];
    }

    public function majorityFor(ResolutionKind $kind): Majority
    {
        return match ($kind) {
            ResolutionKind::Ordinary, ResolutionKind::Election => $this->majorityOrdinary,
            ResolutionKind::Procedural => $this->majorityProcedural,
            ResolutionKind::BylawsAmendment => $this->majorityBylaws,
            ResolutionKind::PurposeChange => $this->majorityPurpose,
            ResolutionKind::Dissolution => $this->majorityDissolution,
        };
    }

    /**
     * @return list<TranslatableMessage>
     */
    public function violations(): array
    {
        $violations = [];
        if ($this->noticeMonths < 0) {
            $violations[] = new TranslatableMessage('association_admin_bylaws.violation_notice_negative');
        }
        $daysInMonth = self::DAYS_IN_MONTH[$this->businessYearStartMonth] ?? null;
        if ($daysInMonth === null || $this->businessYearStartDay < 1 || $this->businessYearStartDay > $daysInMonth) {
            $violations[] = new TranslatableMessage('association_admin_bylaws.violation_business_year_start');
        }
        if ($this->representation === Representation::Joint && $this->jointSignatories < 2) {
            $violations[] = new TranslatableMessage('association_admin_bylaws.violation_joint_signatories');
        }
        if ($this->assemblyNoticeDays !== null && $this->assemblyNoticeDays < 0) {
            $violations[] = new TranslatableMessage('association_admin_bylaws.violation_assembly_notice_negative');
        }
        if ($this->motionDeadlineDays !== null && $this->motionDeadlineDays < 0) {
            $violations[] = new TranslatableMessage('association_admin_bylaws.violation_motion_deadline_negative');
        }
        if ($this->quorumPercent !== null && ($this->quorumPercent < 1 || $this->quorumPercent > 100)) {
            $violations[] = new TranslatableMessage('association_admin_bylaws.violation_quorum');
        }
        if ($this->proxiesPerHolder !== null && $this->proxiesPerHolder < 1) {
            $violations[] = new TranslatableMessage('association_admin_bylaws.violation_proxies_per_holder');
        }

        return $violations;
    }
}
