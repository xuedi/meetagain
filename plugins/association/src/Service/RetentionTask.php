<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use Module\Task\Contract\Cadence;
use Module\Task\Contract\Result;
use Module\Task\Contract\Status;
use Module\Task\Contract\TaskInterface;
use Override;
use Throwable;

final readonly class RetentionTask implements TaskInterface
{
    public const string IDENTIFIER = 'association-retention';

    public function __construct(
        private RetentionService $retention,
    ) {}

    #[Override]
    public function getIdentifier(): string
    {
        return self::IDENTIFIER;
    }

    #[Override]
    public function getCadence(): Cadence
    {
        return new Cadence('50 3 * * *', offloaded: true);
    }

    #[Override]
    public function getDescription(): string
    {
        return 'Deletes the finance documents of each association whose retention period under its jurisdiction has run out: books, vouchers and letters, each class with its own period, never a year the treasurer put on hold. Daily, the bookings of an expired year are folded into the opening balance of their account, so later balances stay right, and an outside contact no remaining document names is deleted.';
    }

    #[Override]
    public function run(): Result
    {
        try {
            return new Result(Status::ok, sprintf('%d finance documents past their retention deleted', $this->retention->runAll()));
        } catch (Throwable $exception) {
            return new Result(Status::exception, $exception->getMessage());
        }
    }
}
