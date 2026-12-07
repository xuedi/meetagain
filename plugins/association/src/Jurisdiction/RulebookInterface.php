<?php declare(strict_types=1);

namespace Plugin\Association\Jurisdiction;

use DateTimeImmutable;
use Plugin\Association\Entity\DeliveryChannel;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * The statutory rules of one jurisdiction: the defaults bylaws start from, the parameters the statute refuses, and
 * the dates it derives from them - the exit date of a notice, the last day an invitation through a channel or a motion
 * still meets its period, and the years a former member's entry is kept after the exit year (null when the
 * jurisdiction sets none). The version names the state of the statute followed.
 */
#[AutoconfigureTag]
interface RulebookInterface
{
    public function getJurisdiction(): string;

    public function getLabel(): string;

    public function defaults(): Parameters;

    /**
     * @return list<TranslatableMessage>
     */
    public function violations(Parameters $parameters): array;

    public function exitDate(DateTimeImmutable $noticeReceivedOn, Parameters $parameters): DateTimeImmutable;

    public function formerRetentionYears(): ?int;

    public function lastDispatchDay(DateTimeImmutable $meetingOn, int $noticeDays, DeliveryChannel $channel): DateTimeImmutable;

    public function lastMotionDay(DateTimeImmutable $meetingOn, int $days): DateTimeImmutable;

    public function version(): string;
}
