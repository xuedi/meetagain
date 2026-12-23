<?php declare(strict_types=1);

namespace Module\Task\Internal;

use DateTimeImmutable;
use DateTimeZone;
use Psr\Log\LoggerInterface;
use Redis;
use RedisException;

readonly class Alarms
{
    public const string KEY = 'task:alarms';

    public function __construct(
        private Redis $redis,
        private LoggerInterface $logger,
    ) {}

    public function set(string $identifier, DateTimeImmutable $when): void
    {
        try {
            $this->redis->zAdd(self::KEY, ['LT'], (float) $when->format('U.u'), $identifier);
        } catch (RedisException $e) {
            $this->logger->error('The alarm of task {identifier} could not be set', [
                'identifier' => $identifier,
                'exception' => $e,
            ]);
        }
    }

    /**
     * @return list<string>
     */
    public function due(DateTimeImmutable $now): array
    {
        $due = $this->redis->zRangeByScore(self::KEY, '-inf', $now->format('U.u'));

        return is_array($due) ? array_values($due) : [];
    }

    public function take(string $identifier): bool
    {
        return $this->redis->zRem(self::KEY, $identifier) === 1;
    }

    /**
     * @return array<string, DateTimeImmutable>
     */
    public function all(): array
    {
        $scores = $this->redis->zRange(self::KEY, 0, -1, ['withscores' => true]);
        $timezone = new DateTimeZone(date_default_timezone_get());
        $alarms = [];
        foreach (is_array($scores) ? $scores : [] as $identifier => $score) {
            $alarms[(string) $identifier] = DateTimeImmutable::createFromTimestamp((float) $score)->setTimezone($timezone);
        }

        return $alarms;
    }
}
