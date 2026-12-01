<?php declare(strict_types=1);

namespace App\Service\Profile;

final readonly class ConfigPrivacyToggle
{
    /**
     * @param array<string, string> $helpParameters
     */
    public function __construct(
        public string $labelKey,
        public bool $currentState,
        public string $toggleUrl,
        public string $csrfTokenId,
        public ?string $hintKey = null,
        public ?string $helpKey = null,
        public array $helpParameters = [],
    ) {}
}
