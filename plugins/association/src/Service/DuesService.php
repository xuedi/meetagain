<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Activity\ActivityService;
use App\Entity\User;
use DateTimeImmutable;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Activity\Messages\FinanceChanged;
use Plugin\Association\Dues\Calculator;
use Plugin\Association\Dues\Period;
use Plugin\Association\Dues\Quote;
use Plugin\Association\Entity\ChargeKind;
use Plugin\Association\Entity\DuesRate;
use Plugin\Association\Entity\DuesRun;
use Plugin\Association\Entity\DuesSchedule;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\MembershipType;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\PaymentMethod;
use Plugin\Association\Repository\ChargeRepository;
use Plugin\Association\Repository\DuesRunRepository;
use Plugin\Association\Repository\DuesScheduleRepository;
use Plugin\Association\Repository\MemberRepository;
use Plugin\Association\Security\FinanceCipher;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

readonly class DuesService
{
    public function __construct(
        private DuesScheduleRepository $schedules,
        private DuesRunRepository $runs,
        private ChargeRepository $charges,
        private MemberRepository $members,
        private MembershipTypeService $types,
        private ChargeService $ledger,
        private Calculator $calculator,
        private FinanceCipher $cipher,
        private ActivityService $activity,
        private EntityManagerInterface $entityManager,
        private TranslatorInterface $translator,
        private ClockInterface $clock,
    ) {}

    public function today(): DateTimeImmutable
    {
        return $this->clock->now()->setTime(0, 0);
    }

    /**
     * @return list<DuesSchedule>
     */
    public function schedules(Organization $organization): array
    {
        return $this->schedules->findForOrganization($organization);
    }

    public function findSchedule(Organization $organization, int $id): ?DuesSchedule
    {
        return $this->schedules->findOneOfOrganization($organization, $id);
    }

    public function inForceOn(Organization $organization, DateTimeImmutable $day): ?DuesSchedule
    {
        return $this->schedules->findInForceOn($organization, $day);
    }

    public function draftSchedule(Organization $organization): DuesSchedule
    {
        $nextYear = (int) $this->today()->format('Y') + 1;
        $schedule = new DuesSchedule($organization, new DateTimeImmutable(sprintf('%d-01-01', $nextYear)), $this->clock->now());
        $latest = $this->schedules($organization)[0] ?? null;
        if ($latest === null) {
            return $schedule;
        }

        $schedule->setLabel($latest->getLabel());
        $schedule->setPeriod($latest->getPeriod());
        $schedule->setProRata($latest->getProRata());
        $schedule->setAgeReference($latest->getAgeReference());
        $schedule->setAdmissionFee($latest->getAdmissionFee());
        foreach ($latest->getRates() as $rate) {
            $copy = new DuesRate($schedule, $rate->getMembershipType());
            $copy->setAgeFrom($rate->getAgeFrom());
            $copy->setAgeTo($rate->getAgeTo());
            $copy->setAmount($rate->getAmount());
            $copy->setPosition($rate->getPosition());
            $schedule->addRate($copy);
        }

        return $schedule;
    }

    public function isUsed(DuesSchedule $schedule): bool
    {
        return $schedule->getId() !== null && $this->runs->countForSchedule($schedule) > 0;
    }

    /**
     * @return list<TranslatableMessage>
     */
    public function scheduleViolations(DuesSchedule $schedule): array
    {
        $violations = [];
        if ($schedule->getAdmissionFee() < 0) {
            $violations[] = new TranslatableMessage('association_admin_dues.violation_negative_amount');
        }
        $byType = [];
        foreach ($schedule->getRates() as $rate) {
            if ($rate->getAmount() < 0) {
                $violations[] = new TranslatableMessage('association_admin_dues.violation_negative_amount');
            }
            $from = $rate->getAgeFrom();
            $to = $rate->getAgeTo();
            if ($from !== null && $to !== null && $from > $to) {
                $violations[] = new TranslatableMessage('association_admin_dues.violation_bracket_reversed', [
                    '%type%' => $rate->getMembershipType()->getName(),
                ]);
            }
            $byType[spl_object_id($rate->getMembershipType())][] = $rate;
        }
        foreach ($byType as $rates) {
            if ($this->overlaps($rates)) {
                $violations[] = new TranslatableMessage('association_admin_dues.violation_bracket_overlap', [
                    '%type%' => $rates[0]->getMembershipType()->getName(),
                ]);
            }
        }
        $other = $this->schedules->findOneBy(['organization' => $schedule->getOrganization(), 'validFrom' => $schedule->getValidFrom()]);
        if ($other !== null && $other !== $schedule) {
            $violations[] = new TranslatableMessage('association_admin_dues.violation_valid_from_taken');
        }

        return $violations;
    }

    public function saveSchedule(DuesSchedule $schedule, ?User $actor): void
    {
        $this->entityManager->persist($schedule);
        $this->entityManager->flush();
        $this->log(FinanceChanged::SCHEDULE_SAVED, (int) $schedule->getId(), $actor);
    }

    public function deleteSchedule(DuesSchedule $schedule, ?User $actor): bool
    {
        if ($this->isUsed($schedule)) {
            return false;
        }
        $id = (int) $schedule->getId();
        $this->entityManager->remove($schedule);
        $this->entityManager->flush();
        $this->log(FinanceChanged::SCHEDULE_DELETED, $id, $actor);

        return true;
    }

    /**
     * @return list<MembershipType>
     */
    public function rateTypes(Organization $organization, ?DuesSchedule $schedule = null): array
    {
        $types = [];
        foreach ($this->types->all($organization) as $type) {
            if (!$type->isArchived() || $schedule !== null && $this->hasRateFor($schedule, $type)) {
                $types[] = $type;
            }
        }

        return $types;
    }

    /**
     * @return list<MembershipType>
     */
    public function typesWithoutRate(DuesSchedule $schedule): array
    {
        $without = [];
        foreach ($this->rateTypes($schedule->getOrganization()) as $type) {
            if (!$this->hasRateFor($schedule, $type)) {
                $without[] = $type;
            }
        }

        return $without;
    }

    public function rateFor(Member $member, DuesSchedule $schedule, Period $period): Quote
    {
        return $this->calculator->quote(
            $schedule,
            $member->getMembershipType(),
            $this->cipher->birthDateOf($member),
            $member->getJoinedOn(),
            $member->getExitOn(),
            $period,
        );
    }

    /**
     * @return list<Period>
     */
    public function periodChoices(Organization $organization): array
    {
        $year = (int) $this->today()->format('Y');
        $choices = [];
        foreach ([$year - 1, $year, $year + 1] as $candidateYear) {
            for ($month = 1; $month <= 12; ++$month) {
                $start = new DateTimeImmutable(sprintf('%04d-%02d-01', $candidateYear, $month));
                $schedule = $this->inForceOn($organization, $start);
                $isPeriodStart = $schedule !== null && (($month - 1) % $schedule->getPeriod()->months()) === 0;
                if ($isPeriodStart && $this->runs->findOneForPeriod($schedule, $start) === null) {
                    $choices[] = $this->calculator->periodStarting($schedule->getPeriod(), $start);
                }
            }
        }

        return $choices;
    }

    public function periodOf(DuesRun $run): Period
    {
        return new Period($run->getPeriodStart(), $run->getPeriodEnd());
    }

    /**
     * @return list<DuesRun>
     */
    public function runs(Organization $organization): array
    {
        return $this->runs->findForOrganization($organization);
    }

    public function findRun(Organization $organization, int $id): ?DuesRun
    {
        return $this->runs->findOneOfOrganization($organization, $id);
    }

    /**
     * @return DuesRun|TranslatableMessage the run, or why none was created
     */
    public function createRun(Organization $organization, DateTimeImmutable $periodStart, DateTimeImmutable $dueOn, ?User $actor): DuesRun|TranslatableMessage
    {
        $schedule = $this->inForceOn($organization, $periodStart);
        if ($schedule === null) {
            return new TranslatableMessage('association_admin_dues.violation_no_schedule');
        }
        if ($this->runs->findOneForPeriod($schedule, $periodStart) !== null) {
            return new TranslatableMessage('association_admin_dues.violation_run_exists');
        }

        $period = $this->calculator->periodStarting($schedule->getPeriod(), $periodStart);
        $run = new DuesRun($schedule, $period->start, $period->end, $dueOn, $this->clock->now());
        $this->entityManager->persist($run);
        $this->entityManager->flush();
        $this->log(FinanceChanged::RUN_CREATED, (int) $run->getId(), $actor);

        return $run;
    }

    public function deleteRun(DuesRun $run, ?User $actor): bool
    {
        if ($run->isIssued()) {
            return false;
        }
        $id = (int) $run->getId();
        $this->entityManager->remove($run);
        $this->entityManager->flush();
        $this->log(FinanceChanged::RUN_DELETED, $id, $actor);

        return true;
    }

    /**
     * @return list<array{member: Member, quote: Quote, payer: Member, method: PaymentMethod, excluded: ?string, admission: int}>
     */
    public function preview(DuesRun $run): array
    {
        $schedule = $run->getSchedule();
        $period = $this->periodOf($run);
        $rows = [];
        foreach ($this->members->findForOrganization($run->getOrganization()) as $member) {
            $isCandidate = !$member->isPseudonymised() && $this->calculator->isActiveIn($member->getJoinedOn(), $member->getExitOn(), $period);
            if (!$isCandidate) {
                continue;
            }
            $payer = $member->getPayer() ?? $member;
            $joinedInside = $period->contains($member->getJoinedOn());
            $owesAdmission = $schedule->getAdmissionFee() > 0 && $joinedInside && !$this->charges->hasAdmission($member);
            $rows[] = [
                'member' => $member,
                'quote' => $this->rateFor($member, $schedule, $period),
                'payer' => $payer,
                'method' => $this->ledger->methodFor($payer, $run->getDueOn()),
                'excluded' => $run->exclusionOf($member->getMemberNumber()),
                'admission' => $owesAdmission ? $schedule->getAdmissionFee() : 0,
            ];
        }

        return $rows;
    }

    public function exclude(DuesRun $run, Member $member, string $reason): void
    {
        if (!$run->isIssued()) {
            $run->exclude($member->getMemberNumber(), mb_substr($reason, 0, 191));
            $this->entityManager->flush();
        }
    }

    public function include(DuesRun $run, Member $member): void
    {
        if (!$run->isIssued()) {
            $run->include($member->getMemberNumber());
            $this->entityManager->flush();
        }
    }

    public function issue(DuesRun $run, ?User $actor): int
    {
        $issued = $this->entityManager->wrapInTransaction(function () use ($run, $actor): int {
            $this->entityManager->lock($run, LockMode::PESSIMISTIC_WRITE);
            $this->entityManager->refresh($run);
            if ($run->isIssued()) {
                return -1;
            }

            $count = 0;
            $description = $this->description($run);
            foreach ($this->preview($run) as $row) {
                if ($row['excluded'] !== null) {
                    continue;
                }
                $member = $row['member'];
                $base = sprintf('%d', (int) $run->getId());
                if ($row['quote']->amount > 0) {
                    $charge = $this->ledger->create(
                        $member,
                        ChargeKind::Dues,
                        $row['quote']->amount,
                        $description,
                        $run->getDueOn(),
                        $this->ledger->reference($member, $base),
                    );
                    $charge->setRun($run);
                    $charge->setPeriod($run->getPeriodStart(), $run->getPeriodEnd());
                    ++$count;
                }
                if ($row['admission'] > 0) {
                    $admission = $this->ledger->create(
                        $member,
                        ChargeKind::Admission,
                        $row['admission'],
                        $this->translator->trans('association_admin_dues.description_admission'),
                        $run->getDueOn(),
                        $this->ledger->reference($member, $base . 'A'),
                    );
                    $admission->setRun($run);
                    ++$count;
                }
            }
            $run->markIssued($this->clock->now(), (string) $actor?->getName());
            $this->entityManager->flush();

            return $count;
        });
        if ($issued >= 0) {
            $this->log(FinanceChanged::RUN_ISSUED, (int) $run->getId(), $actor, $issued);
        }

        return $issued;
    }

    private function description(DuesRun $run): string
    {
        return $this->translator->trans('association_admin_dues.description_dues', [
            '%label%' => $run->getSchedule()->getLabel(),
            '%from%' => $run->getPeriodStart()->format('d.m.Y'),
            '%to%' => $run->getPeriodEnd()->format('d.m.Y'),
        ]);
    }

    private function hasRateFor(DuesSchedule $schedule, MembershipType $type): bool
    {
        foreach ($schedule->getRates() as $rate) {
            if ($rate->getMembershipType() === $type) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<DuesRate> $rates
     */
    private function overlaps(array $rates): bool
    {
        $unbracketed = 0;
        $brackets = [];
        foreach ($rates as $rate) {
            if (!$rate->isAgeBracketed()) {
                ++$unbracketed;
                continue;
            }
            $brackets[] = [$rate->getAgeFrom() ?? 0, $rate->getAgeTo() ?? PHP_INT_MAX];
        }
        if ($unbracketed > 1) {
            return true;
        }
        usort($brackets, static fn(array $a, array $b): int => $a[0] <=> $b[0]);
        for ($index = 1, $count = count($brackets); $index < $count; ++$index) {
            if ($brackets[$index][0] <= $brackets[$index - 1][1]) {
                return true;
            }
        }

        return false;
    }

    private function log(string $change, int $id, ?User $actor, ?int $count = null): void
    {
        $meta = ['change' => $change, 'id' => $id];
        if ($count !== null) {
            $meta['count'] = $count;
        }
        $this->activity->log(FinanceChanged::TYPE, $actor, $meta);
    }
}
