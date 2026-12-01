<?php declare(strict_types=1);

namespace Plugin\Association\Import;

final readonly class Report
{
    /**
     * @param list<Candidate> $candidates
     * @param list<string> $droppedColumns
     */
    public function __construct(
        public array $candidates,
        public array $droppedColumns,
        public int $formerLeftOut,
    ) {}

    /**
     * @return list<Candidate>
     */
    public function valid(): array
    {
        return array_values(array_filter($this->candidates, static fn(Candidate $candidate): bool => $candidate->isValid()));
    }

    /**
     * @return list<Candidate>
     */
    public function rejected(): array
    {
        return array_values(array_filter($this->candidates, static fn(Candidate $candidate): bool => !$candidate->isValid()));
    }

    /**
     * @return list<Candidate>
     */
    public function noted(): array
    {
        $warned = [];
        foreach ($this->valid() as $candidate) {
            if ($candidate->warnings !== [] || $candidate->pseudonymise) {
                $warned[] = $candidate;
            }
        }

        return $warned;
    }

    public function pseudonymisedCount(): int
    {
        $count = 0;
        foreach ($this->valid() as $candidate) {
            if ($candidate->pseudonymise) {
                ++$count;
            }
        }

        return $count;
    }
}
