<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum HoldReason: string
{
    case AssessmentOpen = 'assessment_open';
    case TaxAudit = 'tax_audit';
    case Other = 'other';

    public function label(): string
    {
        return 'association_admin_books.hold_reason_' . $this->value;
    }
}
