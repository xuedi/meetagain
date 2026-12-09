<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum ReportKind: string
{
    case Accounts = 'accounts';
    case Treasurer = 'treasurer';
    case Audit = 'audit';
    case TimelyUse = 'timely_use';

    public function label(): string
    {
        return 'association_admin_books.report_kind_' . $this->value;
    }
}
