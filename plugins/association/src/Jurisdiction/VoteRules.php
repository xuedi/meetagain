<?php declare(strict_types=1);

namespace Plugin\Association\Jurisdiction;

use Plugin\Association\Entity\Body;
use Plugin\Association\Entity\ResolutionKind;
use Symfony\Component\Translation\TranslatableMessage;

final readonly class VoteRules
{
    public function __construct(
        public ?int $quorumPercent = null,
        public Majority $ordinary = Majority::Simple,
        public Majority $procedural = Majority::Simple,
        public Majority $bylaws = Majority::ThreeQuarters,
        public Majority $purpose = Majority::AllMembers,
        public Majority $dissolution = Majority::ThreeQuarters,
        public ?int $proxiesPerHolder = null,
        public ?int $boardQuorumPercent = null,
        public Majority $board = Majority::Simple,
        public Majority $circular = Majority::AllMembers,
        public ?int $circularQuorumPercent = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data, self $defaults): self
    {
        $numbers = [
            'quorum_percent' => $defaults->quorumPercent,
            'proxies_per_holder' => $defaults->proxiesPerHolder,
            'board_quorum_percent' => $defaults->boardQuorumPercent,
            'circular_quorum_percent' => $defaults->circularQuorumPercent,
        ];
        foreach ($numbers as $key => $default) {
            if (array_key_exists($key, $data)) {
                $numbers[$key] = $data[$key] === null ? null : (int) $data[$key];
            }
        }

        return new self(
            quorumPercent: $numbers['quorum_percent'],
            ordinary: Majority::tryFrom((string) ($data['majority_ordinary'] ?? '')) ?? $defaults->ordinary,
            procedural: Majority::tryFrom((string) ($data['majority_procedural'] ?? '')) ?? $defaults->procedural,
            bylaws: Majority::tryFrom((string) ($data['majority_bylaws'] ?? '')) ?? $defaults->bylaws,
            purpose: Majority::tryFrom((string) ($data['majority_purpose'] ?? '')) ?? $defaults->purpose,
            dissolution: Majority::tryFrom((string) ($data['majority_dissolution'] ?? '')) ?? $defaults->dissolution,
            proxiesPerHolder: $numbers['proxies_per_holder'],
            boardQuorumPercent: $numbers['board_quorum_percent'],
            board: Majority::tryFrom((string) ($data['board_majority'] ?? '')) ?? $defaults->board,
            circular: Majority::tryFrom((string) ($data['circular_majority'] ?? '')) ?? $defaults->circular,
            circularQuorumPercent: $numbers['circular_quorum_percent'],
        );
    }

    /**
     * @return array{quorum_percent: ?int, majority_ordinary: string, majority_procedural: string, majority_bylaws: string, majority_purpose: string, majority_dissolution: string, proxies_per_holder: ?int, board_quorum_percent: ?int, board_majority: string, circular_majority: string, circular_quorum_percent: ?int}
     */
    public function toArray(): array
    {
        return [
            'quorum_percent' => $this->quorumPercent,
            'majority_ordinary' => $this->ordinary->value,
            'majority_procedural' => $this->procedural->value,
            'majority_bylaws' => $this->bylaws->value,
            'majority_purpose' => $this->purpose->value,
            'majority_dissolution' => $this->dissolution->value,
            'proxies_per_holder' => $this->proxiesPerHolder,
            'board_quorum_percent' => $this->boardQuorumPercent,
            'board_majority' => $this->board->value,
            'circular_majority' => $this->circular->value,
            'circular_quorum_percent' => $this->circularQuorumPercent,
        ];
    }

    public function majorityFor(ResolutionKind $kind, Body $body = Body::Members, bool $circular = false): Majority
    {
        $meeting = match ($kind) {
            ResolutionKind::Ordinary, ResolutionKind::Election => $this->ordinary,
            ResolutionKind::Procedural => $this->procedural,
            ResolutionKind::BylawsAmendment => $this->bylaws,
            ResolutionKind::PurposeChange => $this->purpose,
            ResolutionKind::Dissolution => $this->dissolution,
        };
        if ($body === Body::Board) {
            $meeting = $this->board;
        }

        return $circular ? $this->circular->stricter($meeting) : $meeting;
    }

    public function quorumFor(Body $body, bool $circular): ?int
    {
        if ($circular) {
            return $this->circular === Majority::AllMembers ? null : $this->circularQuorumPercent;
        }

        return $body === Body::Board ? $this->boardQuorumPercent : $this->quorumPercent;
    }

    /**
     * @return list<TranslatableMessage>
     */
    public function violations(): array
    {
        $violations = [];
        if (!$this->isPercent($this->quorumPercent)) {
            $violations[] = new TranslatableMessage('association_admin_bylaws.violation_quorum');
        }
        if ($this->proxiesPerHolder !== null && $this->proxiesPerHolder < 1) {
            $violations[] = new TranslatableMessage('association_admin_bylaws.violation_proxies_per_holder');
        }
        if (!$this->isPercent($this->boardQuorumPercent)) {
            $violations[] = new TranslatableMessage('association_admin_bylaws.violation_board_quorum');
        }
        if (!$this->isPercent($this->circularQuorumPercent)) {
            $violations[] = new TranslatableMessage('association_admin_bylaws.violation_circular_quorum');
        }

        return $violations;
    }

    private function isPercent(?int $percent): bool
    {
        return $percent === null || $percent >= 1 && $percent <= 100;
    }
}
