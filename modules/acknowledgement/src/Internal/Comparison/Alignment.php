<?php declare(strict_types=1);

namespace Module\Acknowledgement\Internal\Comparison;

final readonly class Alignment
{
    /**
     * @param  list<string> $before
     * @param  list<string> $after
     * @return list<array{?int, ?int}>
     */
    public function pairs(array $before, array $after): array
    {
        $pairs = [];
        $nextBefore = 0;
        $nextAfter = 0;
        foreach ([...$this->matches($before, $after), [count($before), count($after)]] as [$matchBefore, $matchAfter]) {
            while ($nextBefore < $matchBefore || $nextAfter < $matchAfter) {
                $pairs[] = [
                    $nextBefore < $matchBefore ? $nextBefore++ : null,
                    $nextAfter < $matchAfter ? $nextAfter++ : null,
                ];
            }
            if ($matchBefore < count($before)) {
                $pairs[] = [$matchBefore, $matchAfter];
            }
            $nextBefore = $matchBefore + 1;
            $nextAfter = $matchAfter + 1;
        }

        return $pairs;
    }

    /**
     * @param  list<string> $before
     * @param  list<string> $after
     * @return list<array{int, int}> the longest common subsequence
     */
    private function matches(array $before, array $after): array
    {
        $rows = count($before);
        $columns = count($after);
        $lengths = array_fill(0, $rows + 1, array_fill(0, $columns + 1, 0));
        for ($row = $rows - 1; $row >= 0; --$row) {
            for ($column = $columns - 1; $column >= 0; --$column) {
                $lengths[$row][$column] = $before[$row] === $after[$column]
                    ? $lengths[$row + 1][$column + 1] + 1
                    : max($lengths[$row + 1][$column], $lengths[$row][$column + 1]);
            }
        }

        $matches = [];
        $row = 0;
        $column = 0;
        while ($row < $rows && $column < $columns) {
            if ($before[$row] === $after[$column]) {
                $matches[] = [$row++, $column++];
                continue;
            }
            if ($lengths[$row + 1][$column] >= $lengths[$row][$column + 1]) {
                ++$row;
                continue;
            }
            ++$column;
        }

        return $matches;
    }
}
