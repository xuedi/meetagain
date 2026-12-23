<?php declare(strict_types=1);

namespace Module\Ballot\Tests\Functional;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Module\Ballot\Contract\BallotInterface;
use Module\Ballot\Contract\BallotRequest;
use Module\Ballot\Contract\BallotStatus;
use Module\Ballot\Contract\Candidate;
use Module\Ballot\Contract\SettlementMode;
use Module\Ballot\Internal\Cron\SettleDueBallotsCron;
use Module\Ballot\Internal\Notification\OpenBallotNotificationProvider;
use Module\Ballot\Tests\Stub\RecordingSettlementListener;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\Module\Members;

final class DeadlineTest extends KernelTestCase
{
    private const string BALLOT_ROUTE = 'app_ballot_index';

    public function testAClearWinnerIsSettledAutomaticallyOnTheDeadline(): void
    {
        // Arrange
        self::bootKernel();
        $ballots = self::getContainer()->get(BallotInterface::class);
        self::assertInstanceOf(BallotInterface::class, $ballots);
        $listener = self::getContainer()->get(RecordingSettlementListener::class);
        [$first, $second] = $this->voterIds();
        $id = $this->overdueBallot(RecordingSettlementListener::PURPOSE, SettlementMode::Automatic, [$first => ['b'], $second => ['b']]);

        // Act
        $result = $this->runCron();

        // Assert
        self::assertStringContainsString('1 settled', $result);
        self::assertSame(BallotStatus::Settled, $ballots->view($id, $first)?->status);
        self::assertCount(1, $listener->settled);
        self::assertSame('b', $listener->settled[0]->winningKey);
    }

    public function testASecondRunSettlesNothingAgain(): void
    {
        // Arrange
        self::bootKernel();
        $listener = self::getContainer()->get(RecordingSettlementListener::class);
        [$first] = $this->voterIds();
        $this->overdueBallot(RecordingSettlementListener::PURPOSE, SettlementMode::Automatic, [$first => ['b']]);
        $this->runCron();

        // Act
        $second = $this->runCron();

        // Assert
        self::assertStringContainsString('0 settled', $second);
        self::assertCount(1, $listener->settled);
    }

    public function testTheNextRunIsDueAtTheEarliestDeadlineAheadOfAnOpenBallot(): void
    {
        // Arrange
        self::bootKernel();
        $ballots = self::getContainer()->get(BallotInterface::class);
        self::assertInstanceOf(BallotInterface::class, $ballots);
        $task = self::getContainer()->get(SettleDueBallotsCron::class);
        [$first] = $this->voterIds();
        $now = new DateTimeImmutable();
        $withoutBallots = $task->nextDue($now);
        $this->overdueBallot('test.overdue', SettlementMode::Automatic, [$first => ['a']]);
        $onlyOverdue = $task->nextDue($now);
        $id = $ballots->open($this->request('test.ahead', SettlementMode::Automatic, $first));

        // Act
        $ahead = $task->nextDue($now);
        $ballots->abandon($id);
        $abandoned = $task->nextDue($now);

        // Assert
        self::assertNull($withoutBallots);
        self::assertNull($onlyOverdue);
        self::assertEqualsWithDelta($now->modify('+7 days')->getTimestamp(), $ahead?->getTimestamp(), 5);
        self::assertNull($abandoned);
    }

    public function testATieIsTalliedButLeftForAPerson(): void
    {
        // Arrange
        self::bootKernel();
        $ballots = self::getContainer()->get(BallotInterface::class);
        self::assertInstanceOf(BallotInterface::class, $ballots);
        [$first, $second] = $this->voterIds();
        $id = $this->overdueBallot('test.tie', SettlementMode::Automatic, [$first => ['a'], $second => ['b']]);

        // Act
        $result = $this->runCron();

        // Assert
        self::assertStringContainsString('1 left for a person', $result);
        $view = $ballots->view($id, $first);
        self::assertSame(BallotStatus::Tallied, $view?->status);
        self::assertTrue($view->isTied());
        self::assertSame(['a', 'b'], $view->tiedKeys);
    }

    public function testAConfirmedBallotWaitsForAPersonEvenWithAClearWinner(): void
    {
        // Arrange
        self::bootKernel();
        $ballots = self::getContainer()->get(BallotInterface::class);
        self::assertInstanceOf(BallotInterface::class, $ballots);
        [$first, $second] = $this->voterIds();
        $id = $this->overdueBallot('test.confirmed', SettlementMode::Confirmed, [$first => ['a'], $second => ['a']]);

        // Act
        $this->runCron();

        // Assert
        $view = $ballots->view($id, $first);
        self::assertSame(BallotStatus::Tallied, $view?->status);
        self::assertSame('a', $view->winningKey);
    }

    public function testTheBellStaysSilentUntilAMemberHasSomethingToVoteOn(): void
    {
        // Arrange
        self::bootKernel();
        $bell = self::getContainer()->get(OpenBallotNotificationProvider::class);
        $ballots = self::getContainer()->get(BallotInterface::class);
        self::assertInstanceOf(BallotInterface::class, $ballots);
        $member = new Members($this->em())->member('Voter');
        $before = $bell->getNotifications($member);

        // Act
        $ballots->open($this->request('test.bell', SettlementMode::Automatic, (int) $member->getId()));

        // Assert
        $after = $bell->getNotifications($member);
        self::assertSame([], $before);
        self::assertCount(1, $after);
        self::assertSame(self::BALLOT_ROUTE, $after[0]->route);
    }

    /**
     * @param array<int, list<string>> $votes
     */
    private function overdueBallot(string $purpose, SettlementMode $mode, array $votes): int
    {
        $ballots = self::getContainer()->get(BallotInterface::class);
        self::assertInstanceOf(BallotInterface::class, $ballots);
        $id = $ballots->open($this->request($purpose, $mode, (int) array_key_first($votes)));

        foreach ($votes as $userId => $keys) {
            $ballots->cast($id, $userId, $keys);
        }

        self::getContainer()
            ->get(Connection::class)
            ->update('mod_ballot', ['deadline' => new DateTimeImmutable('-1 hour')], ['id' => $id], ['deadline' => Types::DATETIME_IMMUTABLE]);
        $this->em()->clear();

        return $id;
    }

    private function request(string $purpose, SettlementMode $mode, int $openedBy): BallotRequest
    {
        return new BallotRequest(
            $purpose,
            [new Candidate('a', 'Alpha'), new Candidate('b', 'Beta')],
            new DateTimeImmutable('+7 days'),
            $openedBy,
            null,
            settlementMode: $mode,
        );
    }

    private function runCron(): string
    {
        return self::getContainer()->get(SettleDueBallotsCron::class)->run()->message;
    }

    /**
     * @return list<int>
     */
    private function voterIds(): array
    {
        $members = new Members(self::getContainer()->get(EntityManagerInterface::class));

        return [(int) $members->member('First')->getId(), (int) $members->member('Second')->getId()];
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
