<?php declare(strict_types=1);

namespace App\Metrics\Http;

use Symfony\Contracts\Service\ResetInterface;

final class Stats implements ResetInterface
{
    private float $milliseconds = 0.0;

    public function record(float $milliseconds): void
    {
        $this->milliseconds += max(0.0, $milliseconds);
    }

    public function getMilliseconds(): float
    {
        return round($this->milliseconds, 1);
    }

    public function reset(): void
    {
        $this->milliseconds = 0.0;
    }
}
