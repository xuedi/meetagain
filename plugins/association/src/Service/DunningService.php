<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Activity\ActivityService;
use App\Entity\User;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Activity\Messages\FinanceChanged;
use Plugin\Association\Entity\Charge;
use Plugin\Association\Entity\ChargeKind;
use Plugin\Association\Entity\ChargeState;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Notice;
use Plugin\Association\Entity\NoticeKind;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Repository\DebitRepository;
use Symfony\Contracts\Translation\TranslatorInterface;

readonly class DunningService
{
    public function __construct(
        private ChargeService $ledger,
        private NoticeService $notices,
        private MandateService $mandates,
        private DebitRepository $debits,
        private ActivityService $activity,
        private EntityManagerInterface $entityManager,
        private TranslatorInterface $translator,
    ) {}

    /**
     * @return list<array{payer: Member, rows: list<array{charge: Charge, open: int, state: ChargeState}>, total: int, last: ?Notice, next: ?int, due: bool, dueFrom: ?DateTimeImmutable, needsMandate: bool}>
     */
    public function overdue(Organization $organization): array
    {
        $byPayer = [];
        foreach ($this->ledger->all($organization) as $row) {
            if ($row['state'] === ChargeState::Overdue) {
                $byPayer[(int) $row['charge']->getPayer()->getId()][] = $row;
            }
        }

        $today = $this->ledger->today();
        $returned = $this->returnedPayers($organization);
        $groups = [];
        foreach ($byPayer as $payerId => $rows) {
            $payer = $rows[0]['charge']->getPayer();
            $total = 0;
            foreach ($rows as $row) {
                $total += $row['open'];
            }
            $last = $this->lastReminder($payer, $rows);
            $next = ($last?->getLevel() ?? 0) + 1;
            $next = $next > $organization->getDunningLevels() ? null : $next;
            $dueFrom = $last === null ? $today : $last->getSentOn()?->modify(sprintf('+%d days', $organization->getDunningDays()));
            $groups[] = [
                'payer' => $payer,
                'rows' => $rows,
                'total' => $total,
                'last' => $last,
                'next' => $next,
                'due' => $next !== null && $dueFrom !== null && $dueFrom <= $today,
                'dueFrom' => $dueFrom,
                'needsMandate' => isset($returned[$payerId]) && $this->mandates->usableFor($payer) === null,
            ];
        }
        usort($groups, static fn(array $a, array $b): int => $a['payer']->getMemberNumber() <=> $b['payer']->getMemberNumber());

        return $groups;
    }

    /**
     * @param list<int> $payerIds
     * @return array{mailed: int, letters: int}
     */
    public function send(Organization $organization, array $payerIds, ?User $actor): array
    {
        $counts = ['mailed' => 0, 'letters' => 0];
        foreach ($this->overdue($organization) as $group) {
            $level = $group['next'];
            if (!$group['due'] || $level === null || !in_array((int) $group['payer']->getId(), $payerIds, true)) {
                continue;
            }
            $charges = [];
            $total = $group['total'];
            foreach ($group['rows'] as $row) {
                $charges[] = $row['charge'];
            }
            $fee = $organization->dunningFeeFor($level);
            if ($fee > 0) {
                $charges[] = $this->ledger->create(
                    $group['payer'],
                    ChargeKind::DunningFee,
                    $fee,
                    $this->translator->trans('association_admin_dunning.description_fee', ['%level%' => $level]),
                    $this->ledger->today()->modify(sprintf('+%d days', $organization->getDunningDays())),
                );
                $total += $fee;
            }
            $notice = $this->notices->create($group['payer'], NoticeKind::Reminder, $charges, $total, $this->ledger->today());
            $notice->setLevel($level);
            $this->entityManager->flush();
            $mailed = $this->notices->send($notice);
            $counts[$mailed ? 'mailed' : 'letters']++;
        }
        $sent = $counts['mailed'] + $counts['letters'];
        if ($sent > 0) {
            $this->activity->log(FinanceChanged::TYPE, $actor, [
                'change' => FinanceChanged::REMINDERS_SENT,
                'id' => (int) $organization->getId(),
                'count' => $sent,
            ]);
        }

        return $counts;
    }

    /**
     * @param list<array{charge: Charge, open: int, state: ChargeState}> $rows
     */
    private function lastReminder(Member $payer, array $rows): ?Notice
    {
        $last = null;
        foreach ($this->notices->ofPayer($payer, NoticeKind::Reminder) as $notice) {
            $namesOpen = false;
            foreach ($rows as $row) {
                $namesOpen = $namesOpen || $notice->names($row['charge']);
            }
            if ($namesOpen && ($last === null || $notice->getLevel() > $last->getLevel())) {
                $last = $notice;
            }
        }

        return $last;
    }

    /**
     * @return array<int, true>
     */
    private function returnedPayers(Organization $organization): array
    {
        $payers = [];
        foreach ($this->debits->findForOrganization($organization) as $debit) {
            if ($debit->getReturnedOn() !== null) {
                $payers[(int) $debit->getPayer()->getId()] = true;
            }
        }

        return $payers;
    }
}
