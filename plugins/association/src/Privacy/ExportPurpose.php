<?php declare(strict_types=1);

namespace Plugin\Association\Privacy;

enum ExportPurpose: string
{
    case BoardUse = 'board_use';
    case ListRequest = 'list_request';
    case AccessRequest = 'access_request';

    public function label(): string
    {
        return 'association_admin_privacy.purpose_' . $this->value;
    }

    /**
     * @return list<self>
     */
    public static function forList(): array
    {
        return [self::BoardUse, self::ListRequest];
    }
}
