<?php declare(strict_types=1);

namespace Plugin\Association\Jurisdiction;

use Symfony\Component\Translation\TranslatableMessage;

final readonly class BoardRules
{
    public function __construct(
        public ?int $noticeDays = null,
        public bool $virtualAllowed = false,
        public MinutesSigners $minutesSigners = MinutesSigners::ChairAndMinuteTaker,
        public bool $paid = false,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data, self $defaults): self
    {
        $noticeDays = $defaults->noticeDays;
        if (array_key_exists('board_notice_days', $data)) {
            $stored = $data['board_notice_days'];
            $noticeDays = $stored === null ? null : (int) $stored;
        }

        return new self(
            noticeDays: $noticeDays,
            virtualAllowed: (bool) ($data['board_virtual_allowed'] ?? $defaults->virtualAllowed),
            minutesSigners: MinutesSigners::tryFrom((string) ($data['board_minutes_signers'] ?? '')) ?? $defaults->minutesSigners,
            paid: (bool) ($data['board_paid'] ?? $defaults->paid),
        );
    }

    /**
     * @return array{board_notice_days: ?int, board_virtual_allowed: bool, board_minutes_signers: string, board_paid: bool}
     */
    public function toArray(): array
    {
        return [
            'board_notice_days' => $this->noticeDays,
            'board_virtual_allowed' => $this->virtualAllowed,
            'board_minutes_signers' => $this->minutesSigners->value,
            'board_paid' => $this->paid,
        ];
    }

    /**
     * @return list<TranslatableMessage>
     */
    public function violations(): array
    {
        if ($this->noticeDays !== null && $this->noticeDays < 0) {
            return [new TranslatableMessage('association_admin_bylaws.violation_board_notice_negative')];
        }

        return [];
    }
}
