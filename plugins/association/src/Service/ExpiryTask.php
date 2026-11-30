<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use Module\Task\Contract\Cadence;
use Module\Task\Contract\Result;
use Module\Task\Contract\Status;
use Module\Task\Contract\TaskInterface;
use Override;
use Plugin\Association\Repository\ClaimRepository;
use Plugin\Association\Repository\InvitationRepository;
use Symfony\Component\Clock\ClockInterface;
use Throwable;

final readonly class ExpiryTask implements TaskInterface
{
    public const string IDENTIFIER = 'association-expiry';

    public function __construct(
        private ClaimRepository $claims,
        private InvitationRepository $invitations,
        private ClockInterface $clock,
    ) {}

    #[Override]
    public function getIdentifier(): string
    {
        return self::IDENTIFIER;
    }

    #[Override]
    public function getCadence(): Cadence
    {
        return new Cadence('35 3 * * *');
    }

    #[Override]
    public function getDescription(): string
    {
        return 'Deletes expired requests to link a register entry to an account. Daily, claims and invitations past their lifetime are removed, so neither is kept longer than it is useful.';
    }

    #[Override]
    public function run(): Result
    {
        try {
            $now = $this->clock->now();
            $claims = $this->claims->deleteExpired($now);
            $invitations = $this->invitations->deleteExpired($now);

            return new Result(Status::ok, sprintf('%d claims and %d invitations deleted', $claims, $invitations));
        } catch (Throwable $exception) {
            return new Result(Status::exception, $exception->getMessage());
        }
    }
}
