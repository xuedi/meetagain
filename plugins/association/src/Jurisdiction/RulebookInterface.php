<?php declare(strict_types=1);

namespace Plugin\Association\Jurisdiction;

use DateTimeImmutable;
use Plugin\Association\Entity\DeliveryChannel;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * The statutory rules of one jurisdiction: bylaws defaults, the parameters the statute refuses, the dates it derives
 * (notice exit, last invitation and motion day, retention years after exit, null when unset) and how an assembly
 * counts: majority, quorum, the candidate an election round elects (null when none), and how many members a minority
 * demand needs. The version names the state of the statute followed.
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

    public function carried(Majority $majority, Tally $tally): bool;

    public function quorate(Tally $tally, ?int $quorumPercent): bool;

    /**
     * @param list<int> $candidateVotes
     */
    public function elected(array $candidateVotes, int $no, int $abstain, int $round, Majority $majority): ?int;

    public function minorityThreshold(int $members, Parameters $parameters): int;

    public function version(): string;
}
