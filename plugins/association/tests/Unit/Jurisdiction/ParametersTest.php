<?php declare(strict_types=1);

namespace Plugin\Association\Tests\Unit\Jurisdiction;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Plugin\Association\Entity\ResolutionKind;
use Plugin\Association\Entity\SignatureRole;
use Plugin\Association\Jurisdiction\BoardRules;
use Plugin\Association\Jurisdiction\InvitationChannel;
use Plugin\Association\Jurisdiction\Majority;
use Plugin\Association\Jurisdiction\MinorityRules;
use Plugin\Association\Jurisdiction\MinutesSigners;
use Plugin\Association\Jurisdiction\Parameters;
use Plugin\Association\Jurisdiction\Representation;
use Plugin\Association\Jurisdiction\VoteRules;

class ParametersTest extends TestCase
{
    public function testAVersionStoredBeforeTheAssemblyRulesReadsTheDefaults(): void
    {
        // Arrange
        $defaults = new Parameters(0, false, 1, 1, Representation::Majority, 2, false, 21, InvitationChannel::Written, false, true);
        $stored = new Parameters(3, true, 7, 1, Representation::Joint, 3, true)->toArray();
        unset($stored['assembly_notice_days'], $stored['invitation_channel'], $stored['hybrid_allowed'], $stored['virtual_allowed']);

        // Act
        $parameters = Parameters::fromArray($stored, $defaults);

        // Assert
        static::assertSame([21, InvitationChannel::Written, false, true, 3], [
            $parameters->assemblyNoticeDays,
            $parameters->invitationChannel,
            $parameters->hybridAllowed,
            $parameters->virtualAllowed,
            $parameters->noticeMonths,
        ]);
    }

    public function testANoticePeriodStoredAsUnsetStaysUnsetAgainstADefault(): void
    {
        // Arrange
        $defaults = new Parameters(0, false, 1, 1, Representation::Majority, 2, false, 21);
        $stored = new Parameters(0, false, 1, 1, Representation::Majority, 2, false, null)->toArray();

        // Act
        $parameters = Parameters::fromArray($stored, $defaults);

        // Assert
        static::assertNull($parameters->assemblyNoticeDays);
    }

    public function testANegativeAssemblyNoticePeriodIsRefused(): void
    {
        // Arrange
        $parameters = new Parameters(0, false, 1, 1, Representation::Majority, 2, false, -1);

        // Act
        $violations = $parameters->violations();

        // Assert
        static::assertSame(
            ['association_admin_bylaws.violation_assembly_notice_negative'],
            array_map(static fn($violation): string => $violation->getMessage(), $violations),
        );
    }

    public function testAVersionStoredBeforeTheMotionRulesReadsTheDefaults(): void
    {
        // Arrange
        $defaults = new Parameters(0, false, 1, 1, Representation::Majority, 2, false, motionDeadlineDays: 7, urgentMotionsAllowed: true);
        $stored = new Parameters(0, false, 1, 1, Representation::Majority, 2, false, 14)->toArray();
        unset($stored['motion_deadline_days'], $stored['urgent_motions_allowed']);

        // Act
        $parameters = Parameters::fromArray($stored, $defaults);

        // Assert
        static::assertSame([7, true, 14], [$parameters->motionDeadlineDays, $parameters->urgentMotionsAllowed, $parameters->assemblyNoticeDays]);
    }

    public function testAMotionDeadlineStoredAsUnsetStaysUnsetAgainstADefault(): void
    {
        // Arrange
        $defaults = new Parameters(0, false, 1, 1, Representation::Majority, 2, false, motionDeadlineDays: 7);
        $stored = new Parameters(0, false, 1, 1, Representation::Majority, 2, false, motionDeadlineDays: null, urgentMotionsAllowed: true)->toArray();

        // Act
        $parameters = Parameters::fromArray($stored, $defaults);

        // Assert
        static::assertSame([null, true], [$parameters->motionDeadlineDays, $parameters->urgentMotionsAllowed]);
    }

    public function testANegativeMotionDeadlineIsRefused(): void
    {
        // Arrange
        $parameters = new Parameters(0, false, 1, 1, Representation::Majority, 2, false, motionDeadlineDays: -1);

        // Act
        $violations = $parameters->violations();

        // Assert
        static::assertSame(
            ['association_admin_bylaws.violation_motion_deadline_negative'],
            array_map(static fn($violation): string => $violation->getMessage(), $violations),
        );
    }

    public function testTheVoteRulesAndSignersSurviveTheRoundTrip(): void
    {
        // Arrange
        $parameters = new Parameters(
            0,
            false,
            1,
            1,
            Representation::Majority,
            2,
            false,
            votes: new VoteRules(quorumPercent: 25, ordinary: Majority::TwoThirds, purpose: Majority::ThreeQuarters, proxiesPerHolder: 2),
            minutesSigners: MinutesSigners::MinuteTakerAndBoard,
        );

        // Act
        $restored = Parameters::fromArray($parameters->toArray(), new Parameters(0, false, 1, 1, Representation::Majority, 2, false));

        // Assert
        static::assertEquals($parameters, $restored);
    }

    public function testAVersionStoredBeforeTheVoteRulesAndSignersReadsTheDefaults(): void
    {
        // Arrange
        $defaults = new Parameters(
            0,
            false,
            1,
            1,
            Representation::Majority,
            2,
            false,
            votes: new VoteRules(quorumPercent: 10, proxiesPerHolder: 3),
            minutesSigners: MinutesSigners::Chair,
        );
        $stored = new Parameters(0, false, 1, 1, Representation::Majority, 2, false)->toArray();
        foreach ([
            'quorum_percent',
            'majority_ordinary',
            'majority_procedural',
            'majority_bylaws',
            'majority_purpose',
            'majority_dissolution',
            'proxies_per_holder',
            'minutes_signers',
        ] as $key) {
            unset($stored[$key]);
        }

        // Act
        $parameters = Parameters::fromArray($stored, $defaults);

        // Assert
        static::assertSame([10, 3, Majority::ThreeQuarters, Majority::AllMembers, MinutesSigners::Chair], [
            $parameters->votes->quorumPercent,
            $parameters->votes->proxiesPerHolder,
            $parameters->votes->bylaws,
            $parameters->votes->majorityFor(ResolutionKind::PurposeChange),
            $parameters->minutesSigners,
        ]);
    }

    /** @return iterable<string, array{Parameters, string}> */
    public static function voteViolationProvider(): iterable
    {
        yield 'a quorum of zero percent' => [
            new Parameters(0, false, 1, 1, Representation::Majority, 2, false, votes: new VoteRules(quorumPercent: 0)),
            'association_admin_bylaws.violation_quorum',
        ];
        yield 'a quorum above all members' => [
            new Parameters(0, false, 1, 1, Representation::Majority, 2, false, votes: new VoteRules(quorumPercent: 101)),
            'association_admin_bylaws.violation_quorum',
        ];
        yield 'a proxy limit below one' => [
            new Parameters(0, false, 1, 1, Representation::Majority, 2, false, votes: new VoteRules(proxiesPerHolder: 0)),
            'association_admin_bylaws.violation_proxies_per_holder',
        ];
    }

    #[DataProvider('voteViolationProvider')]
    public function testAnImpossibleVoteRuleIsRefused(Parameters $parameters, string $expected): void
    {
        // Act
        $violations = $parameters->violations();

        // Assert
        static::assertSame([$expected], array_map(static fn($violation): string => $violation->getMessage(), $violations));
    }

    public function testElectionsAndOrdinaryResolutionsShareOneMajority(): void
    {
        // Arrange
        $votes = new VoteRules(ordinary: Majority::TwoThirds, procedural: Majority::Simple);

        // Act
        $majorities = [$votes->majorityFor(ResolutionKind::Election), $votes->majorityFor(ResolutionKind::Procedural)];

        // Assert
        static::assertSame([Majority::TwoThirds, Majority::Simple], $majorities);
    }

    public function testAnUnknownStoredSignerValueReadsTheDefault(): void
    {
        // Arrange
        $stored = [...new Parameters(0, false, 1, 1, Representation::Majority, 2, false)->toArray(), 'minutes_signers' => 'notary'];

        // Act
        $parameters = Parameters::fromArray($stored, new Parameters(0, false, 1, 1, Representation::Majority, 2, false));

        // Assert
        static::assertSame([SignatureRole::Chair, SignatureRole::MinuteTaker], $parameters->minutesSigners->roles());
    }

    public function testAVersionStoredBeforeTheBoardAndCircularRulesReadsTheDefaults(): void
    {
        // Arrange
        $defaults = new Parameters(0, false, 1, 1, Representation::Majority, 2, false);

        // Act
        $parameters = Parameters::fromArray(['notice_months' => 3], $defaults);

        // Assert
        static::assertSame([null, false, null, 1, 10, false, null, Majority::Simple, Majority::AllMembers, null], [
            $parameters->board->noticeDays,
            $parameters->board->virtualAllowed,
            $parameters->circularMinimumDays,
            $parameters->minority->numerator,
            $parameters->minority->denominator,
            $parameters->minority->textForm,
            $parameters->votes->boardQuorumPercent,
            $parameters->votes->board,
            $parameters->votes->circular,
            $parameters->votes->circularQuorumPercent,
        ]);
    }

    public function testTheBoardCircularAndMinorityRulesSurviveTheRoundTrip(): void
    {
        // Arrange
        $defaults = new Parameters(0, false, 1, 1, Representation::Majority, 2, false);
        $stored = new Parameters(
            0,
            false,
            1,
            1,
            Representation::Majority,
            2,
            false,
            votes: new VoteRules(boardQuorumPercent: 50, board: Majority::TwoThirds, circular: Majority::Simple, circularQuorumPercent: 40),
            board: new BoardRules(7, true, MinutesSigners::Chair),
            circularMinimumDays: 10,
            minority: new MinorityRules(1, 3, true),
        );

        // Act
        $read = Parameters::fromArray($stored->toArray(), $defaults);

        // Assert
        static::assertEquals($stored, $read);
    }

    /** @return iterable<string, array{Parameters, string}> */
    public static function newViolationProvider(): iterable
    {
        $base = [0, false, 1, 1, Representation::Majority, 2, false];

        yield 'a negative board notice' => [
            new Parameters(...$base, board: new BoardRules(noticeDays: -1)),
            'association_admin_bylaws.violation_board_notice_negative',
        ];
        yield 'a negative circular minimum' => [new Parameters(...$base, circularMinimumDays: -1), 'association_admin_bylaws.violation_circular_days_negative'];
        yield 'a share numerator of zero' => [
            new Parameters(...$base, minority: new MinorityRules(numerator: 0)),
            'association_admin_bylaws.violation_minority_share',
        ];
        yield 'a share above the whole' => [
            new Parameters(...$base, minority: new MinorityRules(3, 2)),
            'association_admin_bylaws.violation_minority_share',
        ];
        yield 'a board quorum of zero' => [
            new Parameters(...$base, votes: new VoteRules(boardQuorumPercent: 0)),
            'association_admin_bylaws.violation_board_quorum',
        ];
        yield 'a circular quorum above all' => [
            new Parameters(...$base, votes: new VoteRules(circularQuorumPercent: 101)),
            'association_admin_bylaws.violation_circular_quorum',
        ];
    }

    #[DataProvider('newViolationProvider')]
    public function testAnImpossibleBoardCircularOrMinorityRuleIsRefused(Parameters $parameters, string $expected): void
    {
        // Act
        $violations = $parameters->violations();

        // Assert
        static::assertSame([$expected], array_map(static fn($violation): string => $violation->getMessage(), $violations));
    }
}
