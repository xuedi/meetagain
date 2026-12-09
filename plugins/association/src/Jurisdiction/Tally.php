<?php declare(strict_types=1);

namespace Plugin\Association\Jurisdiction;

final readonly class Tally
{
    public function __construct(
        public int $yes,
        public int $no,
        public int $abstain,
        public int $present,
        public int $electorate,
        public int $consents = 0,
    ) {}

    public function cast(): int
    {
        return $this->yes + $this->no + $this->abstain;
    }
}
