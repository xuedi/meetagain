<?php declare(strict_types=1);

namespace Plugin\Association\Assembly;

use DateTimeImmutable;
use Plugin\Association\Entity\DeliveryChannel;
use Plugin\Association\Entity\Member;
use Plugin\Association\Jurisdiction\Parameters;
use Symfony\Component\Translation\TranslatableMessage;

final readonly class Readiness
{
    /**
     * @param list<TranslatableMessage> $refusals
     * @param list<TranslatableMessage> $warnings
     * @param list<Recipient> $recipients
     * @param array<string, DateTimeImmutable> $lastDispatchDays channel value => last day
     */
    public function __construct(
        public array $refusals,
        public array $warnings,
        public bool $needsConfirmation,
        public array $recipients,
        public array $lastDispatchDays,
        public Parameters $parameters,
        public ?int $noticeDays = null,
    ) {}

    public function mayDispatch(): bool
    {
        return $this->refusals === [];
    }

    /**
     * @return list<Member>
     */
    public function uncovered(): array
    {
        $uncovered = [];
        foreach ($this->recipients as $recipient) {
            if (!$recipient->isCovered()) {
                $uncovered[] = $recipient->member;
            }
        }

        return $uncovered;
    }

    /**
     * @return array<string, int> channel value => recipients
     */
    public function counts(): array
    {
        $counts = [];
        foreach (DeliveryChannel::cases() as $channel) {
            $counts[$channel->value] = 0;
        }
        foreach ($this->recipients as $recipient) {
            if ($recipient->channel !== null) {
                ++$counts[$recipient->channel->value];
            }
        }

        return $counts;
    }
}
