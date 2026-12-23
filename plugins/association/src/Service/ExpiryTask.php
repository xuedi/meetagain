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
        private RegisterService $register,
        private ImportService $imports,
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
        return new Cadence('35 3 * * *', offloaded: true);
    }

    #[Override]
    public function getDescription(): string
    {
        return 'Deletes expired requests to link a register entry to an account, abandoned register imports, and pseudonymises former members whose retention period has ended. Daily, claims and invitations past their lifetime are removed, an uploaded register file the board never confirmed is deleted once its time limit has passed, and a former member past the end of the retention period keeps only number, dates, type and terms.';
    }

    #[Override]
    public function run(): Result
    {
        try {
            $now = $this->clock->now();
            $claims = $this->claims->deleteExpired($now);
            $invitations = $this->invitations->deleteExpired($now);
            $stashes = $this->imports->sweepExpired();
            $pseudonymised = $this->register->pseudonymiseExpired();

            return new Result(Status::ok, sprintf(
                '%d claims, %d invitations and %d import files deleted, %d former members pseudonymised',
                $claims,
                $invitations,
                $stashes,
                $pseudonymised,
            ));
        } catch (Throwable $exception) {
            return new Result(Status::exception, $exception->getMessage());
        }
    }
}
