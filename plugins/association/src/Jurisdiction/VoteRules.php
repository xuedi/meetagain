<?php declare(strict_types=1);

namespace Plugin\Association\Jurisdiction;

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
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data, self $defaults): self
    {
        $quorum = $defaults->quorumPercent;
        if (array_key_exists('quorum_percent', $data)) {
            $stored = $data['quorum_percent'];
            $quorum = $stored === null ? null : (int) $stored;
        }
        $proxies = $defaults->proxiesPerHolder;
        if (array_key_exists('proxies_per_holder', $data)) {
            $stored = $data['proxies_per_holder'];
            $proxies = $stored === null ? null : (int) $stored;
        }

        return new self(
            quorumPercent: $quorum,
            ordinary: Majority::tryFrom((string) ($data['majority_ordinary'] ?? '')) ?? $defaults->ordinary,
            procedural: Majority::tryFrom((string) ($data['majority_procedural'] ?? '')) ?? $defaults->procedural,
            bylaws: Majority::tryFrom((string) ($data['majority_bylaws'] ?? '')) ?? $defaults->bylaws,
            purpose: Majority::tryFrom((string) ($data['majority_purpose'] ?? '')) ?? $defaults->purpose,
            dissolution: Majority::tryFrom((string) ($data['majority_dissolution'] ?? '')) ?? $defaults->dissolution,
            proxiesPerHolder: $proxies,
        );
    }

    /**
     * @return array{quorum_percent: ?int, majority_ordinary: string, majority_procedural: string, majority_bylaws: string, majority_purpose: string, majority_dissolution: string, proxies_per_holder: ?int}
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
        ];
    }

    public function majorityFor(ResolutionKind $kind): Majority
    {
        return match ($kind) {
            ResolutionKind::Ordinary, ResolutionKind::Election => $this->ordinary,
            ResolutionKind::Procedural => $this->procedural,
            ResolutionKind::BylawsAmendment => $this->bylaws,
            ResolutionKind::PurposeChange => $this->purpose,
            ResolutionKind::Dissolution => $this->dissolution,
        };
    }

    /**
     * @return list<TranslatableMessage>
     */
    public function violations(): array
    {
        $violations = [];
        if ($this->quorumPercent !== null && ($this->quorumPercent < 1 || $this->quorumPercent > 100)) {
            $violations[] = new TranslatableMessage('association_admin_bylaws.violation_quorum');
        }
        if ($this->proxiesPerHolder !== null && $this->proxiesPerHolder < 1) {
            $violations[] = new TranslatableMessage('association_admin_bylaws.violation_proxies_per_holder');
        }

        return $violations;
    }
}
