<?php declare(strict_types=1);

namespace Plugin\Association\Jurisdiction;

use DateTimeImmutable;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * The statutory rules of one jurisdiction: the defaults bylaws start from, the parameters the statute refuses,
 * and the dates the statute derives from them. Bylaws override the defaults within those limits. The retention
 * answer is the number of calendar years a former member's entry is kept after the year of the exit, or null when
 * the jurisdiction sets no default.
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
}
