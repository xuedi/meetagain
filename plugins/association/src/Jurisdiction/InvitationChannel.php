<?php declare(strict_types=1);

namespace Plugin\Association\Jurisdiction;

enum InvitationChannel: string
{
    case TextForm = 'text_form';
    case Written = 'written';

    public function label(): string
    {
        return 'association_admin_bylaws.invitation_channel_' . $this->value;
    }
}
