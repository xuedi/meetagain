<?php declare(strict_types=1);

namespace Plugin\Association\Jurisdiction;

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
        public VoteRules $votes = new VoteRules(),
        public MinutesSigners $minutesSigners = MinutesSigners::ChairAndMinuteTaker,
        public BoardRules $board = new BoardRules(),
        public ?int $circularMinimumDays = null,
        public MinorityRules $minority = new MinorityRules(),
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data, self $defaults): self
    {
        $days = [
            'assembly_notice_days' => $defaults->assemblyNoticeDays,
            'motion_deadline_days' => $defaults->motionDeadlineDays,
            'circular_minimum_days' => $defaults->circularMinimumDays,
        ];
        foreach ($days as $key => $default) {
            if (array_key_exists($key, $data)) {
                $days[$key] = $data[$key] === null ? null : (int) $data[$key];
            }
        }

        return new self(
            noticeMonths: (int) ($data['notice_months'] ?? $defaults->noticeMonths),
            endOfBusinessYearOnly: (bool) ($data['end_of_business_year_only'] ?? $defaults->endOfBusinessYearOnly),
            businessYearStartMonth: (int) ($data['business_year_start_month'] ?? $defaults->businessYearStartMonth),
            businessYearStartDay: (int) ($data['business_year_start_day'] ?? $defaults->businessYearStartDay),
            representation: Representation::tryFrom((string) ($data['representation'] ?? '')) ?? $defaults->representation,
            jointSignatories: (int) ($data['joint_signatories'] ?? $defaults->jointSignatories),
            termHoldover: (bool) ($data['term_holdover'] ?? $defaults->termHoldover),
            assemblyNoticeDays: $days['assembly_notice_days'],
            invitationChannel: InvitationChannel::tryFrom((string) ($data['invitation_channel'] ?? '')) ?? $defaults->invitationChannel,
            hybridAllowed: (bool) ($data['hybrid_allowed'] ?? $defaults->hybridAllowed),
            virtualAllowed: (bool) ($data['virtual_allowed'] ?? $defaults->virtualAllowed),
            motionDeadlineDays: $days['motion_deadline_days'],
            urgentMotionsAllowed: (bool) ($data['urgent_motions_allowed'] ?? $defaults->urgentMotionsAllowed),
            votes: VoteRules::fromArray($data, $defaults->votes),
            minutesSigners: MinutesSigners::tryFrom((string) ($data['minutes_signers'] ?? '')) ?? $defaults->minutesSigners,
            board: BoardRules::fromArray($data, $defaults->board),
            circularMinimumDays: $days['circular_minimum_days'],
            minority: MinorityRules::fromArray($data, $defaults->minority),
        );
    }

    /**
     * @return array{notice_months: int, end_of_business_year_only: bool, business_year_start_month: int, business_year_start_day: int, representation: string, joint_signatories: int, term_holdover: bool, assembly_notice_days: ?int, invitation_channel: string, hybrid_allowed: bool, virtual_allowed: bool, motion_deadline_days: ?int, urgent_motions_allowed: bool, quorum_percent: ?int, majority_ordinary: string, majority_procedural: string, majority_bylaws: string, majority_purpose: string, majority_dissolution: string, proxies_per_holder: ?int, board_quorum_percent: ?int, board_majority: string, circular_majority: string, circular_quorum_percent: ?int, minutes_signers: string, board_notice_days: ?int, board_virtual_allowed: bool, board_minutes_signers: string, board_paid: bool, circular_minimum_days: ?int, minority_numerator: int, minority_denominator: int, minority_text_form: bool}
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
            ...$this->votes->toArray(),
            'minutes_signers' => $this->minutesSigners->value,
            ...$this->board->toArray(),
            'circular_minimum_days' => $this->circularMinimumDays,
            ...$this->minority->toArray(),
        ];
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
        if ($this->circularMinimumDays !== null && $this->circularMinimumDays < 0) {
            $violations[] = new TranslatableMessage('association_admin_bylaws.violation_circular_days_negative');
        }

        return [...$violations, ...$this->board->violations(), ...$this->minority->violations(), ...$this->votes->violations()];
    }
}
