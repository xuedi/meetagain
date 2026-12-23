<?php declare(strict_types=1);

namespace Module\Ballot\Internal\Cron;

use DateTimeImmutable;
use Module\Ballot\Contract\BallotInterface;
use Module\Ballot\Contract\SettlementMode;
use Module\Ballot\Internal\Entity\Ballot;
use Module\Ballot\Internal\Repository\BallotRepository;
use Module\Task\Contract\Cadence;
use Module\Task\Contract\Result;
use Module\Task\Contract\Status;
use Module\Task\Contract\WakeableInterface;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

readonly class SettleDueBallotsCron implements WakeableInterface
{
    public const string IDENTIFIER = 'ballot.settle-due';

    public function __construct(
        private BallotRepository $ballots,
        private BallotInterface $ballotService,
        private LoggerInterface $logger,
    ) {}

    #[Override]
    public function getIdentifier(): string
    {
        return self::IDENTIFIER;
    }

    #[Override]
    public function getCadence(): Cadence
    {
        return new Cadence('20 * * * *', offloaded: true);
    }

    #[Override]
    public function getDescription(): string
    {
        return 'Settles ballots whose deadline has passed. It runs at the deadline of the next open ballot, and an hourly run is the safety check. Every open ballot past its deadline is tallied; when it is set to settle automatically and has a single winner, the winner is settled and handed to the feature that opened the ballot, such as a venue vote on an event. A ballot set to manual settlement, a tie, or a ballot without votes stays undecided for a person to settle - the run message counts these as left for a person.';
    }

    #[Override]
    public function nextDue(DateTimeImmutable $after): ?DateTimeImmutable
    {
        return $this->ballots->findNextDeadlineAfter($after);
    }

    #[Override]
    public function run(): Result
    {
        $settled = 0;
        $waiting = 0;
        $errors = 0;

        foreach ($this->ballots->findDue(new DateTimeImmutable('now')) as $ballot) {
            try {
                if ($this->process($ballot)) {
                    $settled++;
                    continue;
                }
                $waiting++;
            } catch (Throwable $e) {
                $errors++;
                $this->logger->error('SettleDueBallotsCron: failed to settle ballot', [
                    'ballot_id' => $ballot->getId(),
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return new Result($errors > 0 ? Status::error : Status::ok, sprintf('%d settled, %d left for a person, %d errors', $settled, $waiting, $errors));
    }

    private function process(Ballot $ballot): bool
    {
        $ballotId = (int) $ballot->getId();
        $outcome = $this->ballotService->tally($ballotId);

        if ($ballot->getSettlementMode() !== SettlementMode::Automatic || $outcome->winningKey === null) {
            return false;
        }

        $this->ballotService->settle($ballotId, $outcome->winningKey);

        return true;
    }
}
