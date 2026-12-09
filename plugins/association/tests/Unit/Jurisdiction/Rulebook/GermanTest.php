<?php declare(strict_types=1);

namespace Plugin\Association\Tests\Unit\Jurisdiction\Rulebook;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Plugin\Association\Entity\DeliveryChannel;
use Plugin\Association\Entity\ExemptionKind;
use Plugin\Association\Entity\ExemptionNotice;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\ReceiptKind;
use Plugin\Association\Jurisdiction\Majority;
use Plugin\Association\Jurisdiction\MinorityRules;
use Plugin\Association\Jurisdiction\NoticeCalendar;
use Plugin\Association\Jurisdiction\Parameters;
use Plugin\Association\Jurisdiction\Representation;
use Plugin\Association\Jurisdiction\Rulebook\German;
use Plugin\Association\Jurisdiction\Tally;
use Plugin\Association\Jurisdiction\VoteArithmetic;

class GermanTest extends TestCase
{
    /** @return iterable<string, array{string, Parameters, string}> */
    public static function exitProvider(): iterable
    {
        yield 'no bylaws rule leaves on receipt' => ['2026-05-14', new Parameters(0, false, 1, 1, Representation::Majority, 2, false), '2026-05-14'];
        yield 'a notice period ends on the same day number' => ['2026-05-14', new Parameters(3, false, 1, 1, Representation::Majority, 2, false), '2026-08-14'];
        yield 'a notice period ending in a shorter month ends on its last day' => [
            '2026-11-30',
            new Parameters(3, false, 1, 1, Representation::Majority, 2, false),
            '2027-02-28',
        ];
        yield 'end of business year with no notice period' => ['2026-05-14', new Parameters(0, true, 1, 1, Representation::Majority, 2, false), '2026-12-31'];
        yield 'notice and end of year, received in time' => ['2026-09-30', new Parameters(3, true, 1, 1, Representation::Majority, 2, false), '2026-12-31'];
        yield 'notice and end of year, received a day late' => ['2026-10-01', new Parameters(3, true, 1, 1, Representation::Majority, 2, false), '2027-12-31'];
        yield 'a business year starting in July' => ['2026-02-10', new Parameters(0, true, 7, 1, Representation::Majority, 2, false), '2026-06-30'];
        yield 'a business year starting in July, notice crossing it' => [
            '2026-05-10',
            new Parameters(2, true, 7, 1, Representation::Majority, 2, false),
            '2027-06-30',
        ];
        yield 'notice received on the last day of the business year' => [
            '2026-12-31',
            new Parameters(0, true, 1, 1, Representation::Majority, 2, false),
            '2026-12-31',
        ];
        yield 'the statutory maximum notice' => ['2026-01-15', new Parameters(24, false, 1, 1, Representation::Majority, 2, false), '2028-01-15'];
    }

    #[DataProvider('exitProvider')]
    public function testTheExitDateFollowsTheBylaws(string $received, Parameters $parameters, string $expected): void
    {
        // Arrange
        $rulebook = new German(new NoticeCalendar(), new VoteArithmetic());

        // Act
        $exit = $rulebook->exitDate(new DateTimeImmutable($received . ' 15:30'), $parameters);

        // Assert
        static::assertSame($expected, $exit->format('Y-m-d'));
    }

    public function testANoticePeriodBeyondTheStatutoryCapIsRefused(): void
    {
        // Arrange
        $rulebook = new German(new NoticeCalendar(), new VoteArithmetic());

        // Act
        $atCap = $rulebook->violations(new Parameters(German::MAXIMUM_NOTICE_MONTHS, false, 1, 1, Representation::Majority, 2, false));
        $overCap = $rulebook->violations(new Parameters(German::MAXIMUM_NOTICE_MONTHS + 1, false, 1, 1, Representation::Majority, 2, false));

        // Assert
        static::assertSame([], $atCap);
        static::assertSame(
            ['association_admin_bylaws.violation_notice_cap_de'],
            array_map(static fn($violation): string => $violation->getMessage(), $overCap),
        );
    }

    /** @return iterable<string, array{int, int, bool}> */
    public static function businessYearStartProvider(): iterable
    {
        yield 'first of January' => [1, 1, true];
        yield 'twenty-eighth of February' => [2, 28, true];
        yield 'twenty-ninth of February' => [2, 29, false];
        yield 'thirty-first of April' => [4, 31, false];
        yield 'month thirteen' => [13, 1, false];
    }

    #[DataProvider('businessYearStartProvider')]
    public function testABusinessYearMustStartOnADayEveryYearHas(int $month, int $day, bool $valid): void
    {
        // Arrange
        $parameters = new Parameters(0, true, $month, $day, Representation::Majority, 2, false);

        // Act
        $violations = $parameters->violations();

        // Assert
        static::assertSame($valid, $violations === []);
    }

    /** @return iterable<string, array{string, int, DeliveryChannel, string}> */
    public static function dispatchProvider(): iterable
    {
        yield 'an e-mail counts as received the next day, and neither end day counts' => ['2026-03-20 19:00', 14, DeliveryChannel::Email, '2026-03-04'];
        yield 'a letter counts as received on the third day' => ['2026-03-20 19:00', 14, DeliveryChannel::Letter, '2026-03-02'];
        yield 'a hand-over is received on the day' => ['2026-03-20 19:00', 14, DeliveryChannel::Handover, '2026-03-05'];
        yield 'counting back across a leap day' => ['2028-03-10 18:00', 14, DeliveryChannel::Email, '2028-02-23'];
        yield 'counting back across the turn of the year' => ['2027-01-08 19:00', 21, DeliveryChannel::Letter, '2026-12-14'];
        yield 'no notice period still keeps the day of receipt apart' => ['2026-03-20 19:00', 0, DeliveryChannel::Email, '2026-03-18'];
    }

    #[DataProvider('dispatchProvider')]
    public function testTheLastDispatchDayLeavesTheFullNoticePeriodBetweenReceiptAndAssembly(
        string $meeting,
        int $noticeDays,
        DeliveryChannel $channel,
        string $expected,
    ): void {
        // Arrange
        $rulebook = new German(new NoticeCalendar(), new VoteArithmetic());

        // Act
        $lastDay = $rulebook->lastDispatchDay(new DateTimeImmutable($meeting), $noticeDays, $channel);

        // Assert
        static::assertSame($expected, $lastDay->format('Y-m-d'));
    }

    /** @return iterable<string, array{string, int, string}> */
    public static function motionProvider(): iterable
    {
        yield 'seven days before a meeting on 30 April, the meeting day not counted' => ['2026-04-30 19:00', 7, '2026-04-22'];
        yield 'counting back across the turn of the month' => ['2026-03-03 19:00', 7, '2026-02-23'];
        yield 'no days still keeps the meeting day apart' => ['2026-04-30 19:00', 0, '2026-04-29'];
    }

    #[DataProvider('motionProvider')]
    public function testTheLastMotionDayLeavesTheFullPeriodBeforeTheMeetingDay(string $meeting, int $days, string $expected): void
    {
        // Arrange
        $rulebook = new German(new NoticeCalendar(), new VoteArithmetic());

        // Act
        $lastDay = $rulebook->lastMotionDay(new DateTimeImmutable($meeting), $days);

        // Assert
        static::assertSame($expected, $lastDay->format('Y-m-d'));
    }

    /** @return iterable<string, array{Majority, Tally, bool}> */
    public static function majorityProvider(): iterable
    {
        yield 'simple: more yes than no carries' => [Majority::Simple, new Tally(5, 4, 0, 9, 20), true];
        yield 'simple: a tie never carries' => [Majority::Simple, new Tally(4, 4, 0, 8, 20), false];
        yield 'simple: abstentions are not counted' => [Majority::Simple, new Tally(3, 2, 10, 15, 20), true];
        yield 'simple: no votes cast carries nothing' => [Majority::Simple, new Tally(0, 0, 6, 6, 20), false];
        yield 'two thirds: exactly two thirds carries' => [Majority::TwoThirds, new Tally(2, 1, 0, 3, 20), true];
        yield 'two thirds: just below does not' => [Majority::TwoThirds, new Tally(5, 3, 0, 8, 20), false];
        yield 'three quarters: 3 yes and 1 no carries' => [Majority::ThreeQuarters, new Tally(3, 1, 0, 4, 20), true];
        yield 'three quarters: 2 yes and 1 no does not' => [Majority::ThreeQuarters, new Tally(2, 1, 0, 3, 20), false];
        yield 'three quarters: abstentions do not count against it' => [Majority::ThreeQuarters, new Tally(3, 1, 30, 34, 40), true];
        yield 'all members: every voter of the electorate' => [Majority::AllMembers, new Tally(10, 0, 0, 10, 10), true];
        yield 'all members: an absent voter is missing' => [Majority::AllMembers, new Tally(9, 0, 0, 9, 10), false];
        yield 'all members: the absent voter consented' => [Majority::AllMembers, new Tally(9, 0, 0, 9, 10, 1), true];
        yield 'all members: one abstention blocks it' => [Majority::AllMembers, new Tally(9, 0, 1, 10, 10), false];
    }

    #[DataProvider('majorityProvider')]
    public function testAResolutionCarriesAtItsMajority(Majority $majority, Tally $tally, bool $expected): void
    {
        // Arrange
        $rulebook = new German(new NoticeCalendar(), new VoteArithmetic());

        // Act
        $carried = $rulebook->carried($majority, $tally);

        // Assert
        static::assertSame($expected, $carried);
    }

    /** @return iterable<string, array{?int, int, bool}> */
    public static function quorumProvider(): iterable
    {
        yield 'no quorum in the bylaws' => [null, 1, true];
        yield 'exactly the quorum' => [25, 10, true];
        yield 'one below the quorum' => [25, 9, false];
    }

    #[DataProvider('quorumProvider')]
    public function testTheQuorumCountsTheWeightPresentAgainstTheElectorate(?int $percent, int $present, bool $expected): void
    {
        // Arrange
        $rulebook = new German(new NoticeCalendar(), new VoteArithmetic());

        // Act
        $quorate = $rulebook->quorate(new Tally(0, 0, 0, $present, 40), $percent);

        // Assert
        static::assertSame($expected, $quorate);
    }

    /** @return iterable<string, array{list<int>, int, int, int, ?int}> */
    public static function electionProvider(): iterable
    {
        yield 'a single candidate with more yes than no' => [[12], 3, 4, 1, 0];
        yield 'a single candidate with a tie' => [[5], 5, 0, 1, null];
        yield 'round one: the leader has more than all others together' => [[11, 6, 3], 1, 5, 1, 0];
        yield 'round one: no absolute majority' => [[9, 7, 5], 0, 0, 1, null];
        yield 'round two: the most votes win' => [[8, 10], 4, 2, 2, 1];
        yield 'round two: a tie elects nobody' => [[9, 9], 0, 0, 2, null];
    }

    /** @param list<int> $votes */
    #[DataProvider('electionProvider')]
    public function testAnElectionRoundElectsItsLeader(array $votes, int $no, int $abstain, int $round, ?int $expected): void
    {
        // Arrange
        $rulebook = new German(new NoticeCalendar(), new VoteArithmetic());

        // Act
        $elected = $rulebook->elected($votes, $no, $abstain, $round, Majority::Simple);

        // Assert
        static::assertSame($expected, $elected);
    }

    public function testAShareAboveHalfOfTheMembersIsRefused(): void
    {
        // Arrange
        $rulebook = new German(new NoticeCalendar(), new VoteArithmetic());
        $parameters = new Parameters(0, false, 1, 1, Representation::Majority, 2, false, minority: new MinorityRules(2, 3));

        // Act
        $violations = $rulebook->violations($parameters);

        // Assert
        static::assertSame(
            ['association_admin_bylaws.violation_minority_cap_de'],
            array_map(static fn($violation): string => $violation->getMessage(), $violations),
        );
    }

    public function testTheThresholdReadsTheBylawsShare(): void
    {
        // Arrange
        $rulebook = new German(new NoticeCalendar(), new VoteArithmetic());
        $parameters = new Parameters(0, false, 1, 1, Representation::Majority, 2, false, minority: new MinorityRules(1, 3));

        // Act
        $threshold = $rulebook->minorityThreshold(100, $parameters);

        // Assert
        static::assertSame(34, $threshold);
    }

    public function testReceiptsMayBeIssuedForFiveYearsAfterANoticeAndThreeAfterADetermination(): void
    {
        // Arrange
        $rulebook = new German(new NoticeCalendar(), new VoteArithmetic());
        $organization = new Organization('7', new DateTimeImmutable('2020-01-01'));
        $notice = new ExemptionNotice($organization, new DateTimeImmutable('2024-02-29'), new DateTimeImmutable('2024-03-01'));
        $notice->setKind(ExemptionKind::Notice);
        $determination = new ExemptionNotice($organization, new DateTimeImmutable('2025-08-15'), new DateTimeImmutable('2025-08-16'));
        $determination->setKind(ExemptionKind::Determination);

        // Act
        $noticeDay = $rulebook->lastReceiptDay($notice);
        $determinationDay = $rulebook->lastReceiptDay($determination);

        // Assert
        static::assertSame('2029-02-28', $noticeDay?->format('Y-m-d'));
        static::assertSame('2028-08-15', $determinationDay?->format('Y-m-d'));
        static::assertTrue($rulebook->issuesReceipts());
        static::assertSame('@Association/receipts/de/money_collective.html.twig', $rulebook->receiptTemplate(ReceiptKind::MoneyCollective));
    }
}
