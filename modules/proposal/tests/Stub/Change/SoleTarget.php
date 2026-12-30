<?php declare(strict_types=1);

namespace Module\Proposal\Tests\Stub\Change;

use Module\Proposal\Contract\Change\JointTargetInterface;
use Module\Proposal\Contract\Change\SoleReviewerTargetInterface;
use Override;

final class SoleTarget extends Target implements SoleReviewerTargetInterface, JointTargetInterface
{
    public const string TYPE = 'stub_sole';

    /** @var list<array{targetId: int, values: array<string, ?string>}> */
    public array $joint = [];

    #[Override]
    public function getTargetType(): string
    {
        return self::TYPE;
    }

    #[Override]
    public function getApplyScope(int $targetId): ?array
    {
        return null;
    }

    #[Override]
    public function applyTogether(int $targetId, array $values): void
    {
        $this->joint[] = ['targetId' => $targetId, 'values' => $values];
    }
}
