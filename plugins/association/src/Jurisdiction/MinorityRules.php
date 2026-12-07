<?php declare(strict_types=1);

namespace Plugin\Association\Jurisdiction;

use Symfony\Component\Translation\TranslatableMessage;

final readonly class MinorityRules
{
    public function __construct(
        public int $numerator = 1,
        public int $denominator = 10,
        public bool $textForm = false,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data, self $defaults): self
    {
        return new self(
            numerator: (int) ($data['minority_numerator'] ?? $defaults->numerator),
            denominator: (int) ($data['minority_denominator'] ?? $defaults->denominator),
            textForm: (bool) ($data['minority_text_form'] ?? $defaults->textForm),
        );
    }

    /**
     * @return array{minority_numerator: int, minority_denominator: int, minority_text_form: bool}
     */
    public function toArray(): array
    {
        return [
            'minority_numerator' => $this->numerator,
            'minority_denominator' => $this->denominator,
            'minority_text_form' => $this->textForm,
        ];
    }

    /**
     * @return list<TranslatableMessage>
     */
    public function violations(): array
    {
        if ($this->numerator < 1 || $this->numerator > $this->denominator) {
            return [new TranslatableMessage('association_admin_bylaws.violation_minority_share')];
        }

        return [];
    }
}
