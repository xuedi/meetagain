<?php declare(strict_types=1);

namespace App\Service\Member;

use App\Enum\SupportAudience;
use DateTimeImmutable;

final readonly class Restriction
{
    /**
     * @param string                $id          stable per member, names the restriction in the message form's URL
     * @param array<string, string> $labelParams
     * @param bool                  $isInForce   whether it closes the current request, not only some other place
     * @param string|null           $resolveUrl  where the member settles it; without one the section offers the message form
     */
    public function __construct(
        public string $id,
        public string $labelKey,
        public bool $isInForce,
        public array $labelParams = [],
        public ?string $reason = null,
        public ?DateTimeImmutable $since = null,
        public SupportAudience $audience = SupportAudience::Admin,
        public ?string $resolveUrl = null,
        public ?string $resolveLabelKey = null,
    ) {}
}
