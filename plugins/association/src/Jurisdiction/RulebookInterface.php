<?php declare(strict_types=1);

namespace Plugin\Association\Jurisdiction;

use DateTimeImmutable;
use Plugin\Association\Books\AllowanceKind;
use Plugin\Association\Books\CategoryDefault;
use Plugin\Association\Books\Counter;
use Plugin\Association\Books\TimelyUseRules;
use Plugin\Association\Entity\DeliveryChannel;
use Plugin\Association\Entity\ExemptionNotice;
use Plugin\Association\Entity\ReceiptKind;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * The statutory rules of one jurisdiction: bylaws defaults, refused parameters, derived dates (null when unset), how an
 * assembly counts, whether receipts exist, and for the books the dated legal values, spheres, default categories,
 * counters, allowance kinds, timely-use rules and retention periods; an empty answer switches a feature off. The
 * version names the state of the statute followed.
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

    public function issuesReceipts(): bool;

    public function receiptTemplate(ReceiptKind $kind): ?string;

    public function receiptTemplateVersion(): ?string;

    public function lastReceiptDay(ExemptionNotice $notice): ?DateTimeImmutable;

    /**
     * @return list<LegalValue>
     */
    public function legalValues(): array;

    /**
     * @return list<string>
     */
    public function spheres(): array;

    /**
     * @return list<CategoryDefault>
     */
    public function defaultCategories(): array;

    /**
     * @return list<Counter>
     */
    public function counters(): array;

    /**
     * @return list<AllowanceKind>
     */
    public function allowanceKinds(): array;

    public function liabilityCapKey(): ?string;

    public function timelyUse(): ?TimelyUseRules;

    /**
     * @return array<string, string> retention class => legal value key
     */
    public function retentionPeriods(): array;

    public function retentionEndsOn(DateTimeImmutable $documentDate, int $years): DateTimeImmutable;

    public function version(): string;
}
