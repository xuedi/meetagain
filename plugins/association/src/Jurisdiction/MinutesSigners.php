<?php declare(strict_types=1);

namespace Plugin\Association\Jurisdiction;

use Plugin\Association\Entity\SignatureRole;

enum MinutesSigners: string
{
    case ChairAndMinuteTaker = 'chair_and_minute_taker';
    case MinuteTakerAndBoard = 'minute_taker_and_board';
    case Chair = 'chair';

    public function label(): string
    {
        return 'association_admin_bylaws.minutes_signers_' . $this->value;
    }

    /**
     * @return list<SignatureRole>
     */
    public function roles(): array
    {
        return match ($this) {
            self::ChairAndMinuteTaker => [SignatureRole::Chair, SignatureRole::MinuteTaker],
            self::MinuteTakerAndBoard => [SignatureRole::MinuteTaker, SignatureRole::Board],
            self::Chair => [SignatureRole::Chair],
        };
    }
}
