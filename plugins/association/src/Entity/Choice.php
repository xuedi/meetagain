<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum Choice: string
{
    case Yes = 'yes';
    case No = 'no';
    case Abstain = 'abstain';

    public function label(): string
    {
        return 'association_resolution.choice_' . $this->value;
    }
}
