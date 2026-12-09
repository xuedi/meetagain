<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum ReceiptKind: string
{
    case Money = 'money';
    case MoneyCollective = 'money_collective';
    case InKind = 'in_kind';

    public function label(): string
    {
        return 'association_admin_receipts.kind_' . $this->value;
    }
}
