<?php declare(strict_types=1);

namespace Plugin\Association\Tests\Unit\Jurisdiction;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Plugin\Association\Entity\Body;
use Plugin\Association\Entity\ResolutionKind;
use Plugin\Association\Jurisdiction\Majority;
use Plugin\Association\Jurisdiction\VoteRules;

class VoteRulesTest extends TestCase
{
    /** @return iterable<string, array{VoteRules, ResolutionKind, Body, bool, Majority}> */
    public static function majorityProvider(): iterable
    {
        $statute = new VoteRules();
        $lowered = new VoteRules(circular: Majority::Simple, circularQuorumPercent: 50);
        $board = new VoteRules(board: Majority::TwoThirds);

        yield 'a members meeting reads the kind' => [$statute, ResolutionKind::BylawsAmendment, Body::Members, false, Majority::ThreeQuarters];
        yield 'a board meeting reads the board majority whatever the kind' => [$board, ResolutionKind::Procedural, Body::Board, false, Majority::TwoThirds];
        yield 'a circular under the statute needs every elector' => [$statute, ResolutionKind::Ordinary, Body::Members, true, Majority::AllMembers];
        yield 'a board circular under the statute needs every elector' => [$board, ResolutionKind::Ordinary, Body::Board, true, Majority::AllMembers];
        yield 'a lowered circular counts the replies' => [$lowered, ResolutionKind::Ordinary, Body::Members, true, Majority::Simple];
        yield 'a lowered circular never undercuts the kind' => [$lowered, ResolutionKind::BylawsAmendment, Body::Members, true, Majority::ThreeQuarters];
    }

    #[DataProvider('majorityProvider')]
    public function testTheMajorityFollowsKindBodyAndForm(VoteRules $rules, ResolutionKind $kind, Body $body, bool $circular, Majority $expected): void
    {
        // Act
        $majority = $rules->majorityFor($kind, $body, $circular);

        // Assert
        static::assertSame($expected, $majority);
    }

    public function testTheParticipationQuorumAppliesOnlyToALoweredCircular(): void
    {
        // Arrange
        $statute = new VoteRules(circularQuorumPercent: 50);
        $lowered = new VoteRules(circular: Majority::Simple, circularQuorumPercent: 50, boardQuorumPercent: 60, quorumPercent: 10);

        // Act
        $quorums = [
            $statute->quorumFor(Body::Members, true),
            $lowered->quorumFor(Body::Members, true),
            $lowered->quorumFor(Body::Board, false),
            $lowered->quorumFor(Body::Members, false),
        ];

        // Assert
        static::assertSame([null, 50, 60, 10], $quorums);
    }
}
