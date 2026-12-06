<?php declare(strict_types=1);

namespace App\Emails;

use Module\Email\Contract\DateValue;

final readonly class MockSampleDates
{
    public function __construct(
        public DateValue $createdAt,
        public DateValue $expiresAt,
        public DateValue $chargeDate,
        public DateValue $retryDate,
        public DateValue $suspendedSince,
        public DateValue $erasureDate,
    ) {}
}
