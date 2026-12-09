<?php declare(strict_types=1);

namespace Plugin\Association\Jurisdiction;

final readonly class VoteArithmetic
{
    public function carried(Majority $majority, Tally $tally): bool
    {
        if ($majority === Majority::AllMembers) {
            return $tally->no === 0 && $tally->abstain === 0 && $tally->yes > 0 && ($tally->yes + $tally->consents) >= $tally->electorate;
        }

        $counted = $tally->yes + $tally->no;
        if (($tally->yes * 2) <= $counted) {
            return false;
        }

        return match ($majority) {
            Majority::TwoThirds => ($tally->yes * 3) >= ($counted * 2),
            Majority::ThreeQuarters => ($tally->yes * 4) >= ($counted * 3),
            default => true,
        };
    }

    public function quorate(Tally $tally, ?int $quorumPercent): bool
    {
        return $quorumPercent === null || ($tally->present * 100) >= ($tally->electorate * $quorumPercent);
    }

    /**
     * @param list<int> $candidateVotes
     */
    public function elected(array $candidateVotes, int $no, int $abstain, int $round, Majority $majority): ?int
    {
        $top = $candidateVotes === [] ? 0 : max($candidateVotes);
        $leaders = array_keys($candidateVotes, $top, true);
        if ($top === 0 || count($leaders) !== 1) {
            return null;
        }
        if ($round > 1) {
            return $leaders[0];
        }

        $against = array_sum($candidateVotes) - $top + $no;

        return $this->carried($majority, new Tally($top, $against, $abstain, 0, 0)) ? $leaders[0] : null;
    }

    public function minorityThreshold(int $members, int $numerator, int $denominator): int
    {
        if ($denominator < 1) {
            return max(1, $members);
        }

        return max(1, intdiv(($members * $numerator) + $denominator - 1, $denominator));
    }
}
