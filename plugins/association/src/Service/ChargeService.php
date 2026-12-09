<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Activity\ActivityService;
use App\Entity\User;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Activity\Messages\FinanceChanged;
use Plugin\Association\Entity\Allocation;
use Plugin\Association\Entity\AllocationSource;
use Plugin\Association\Entity\BankEntry;
use Plugin\Association\Entity\Charge;
use Plugin\Association\Entity\ChargeKind;
use Plugin\Association\Entity\ChargeState;
use Plugin\Association\Entity\Debit;
use Plugin\Association\Entity\DuesRun;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\PaymentMethod;
use Plugin\Association\Repository\ChargeRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Translation\TranslatableMessage;

readonly class ChargeService
{
    public function __construct(
        private ChargeRepository $charges,
        private MandateService $mandates,
        private ActivityService $activity,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {}

    public function today(): DateTimeImmutable
    {
        return $this->clock->now()->setTime(0, 0);
    }

    public function find(Organization $organization, int $id): ?Charge
    {
        return $this->charges->findOneOfOrganization($organization, $id);
    }

    /**
     * @param list<int> $ids
     * @return list<Charge>
     */
    public function findMany(Organization $organization, array $ids): array
    {
        return $this->charges->findManyOfOrganization($organization, $ids);
    }

    public function findByReference(Organization $organization, string $reference): ?Charge
    {
        return $this->charges->findOneByReference($organization, $reference);
    }

    /**
     * @return array<int, int> charge id => credited amount
     */
    public function credited(Organization $organization): array
    {
        $credited = [];
        foreach ($organization->getId() === null ? [] : $this->charges->findCreditsFor($organization) as $credit) {
            $corrects = $credit->getCorrects();
            if ($corrects !== null) {
                $credited[(int) $corrects->getId()] = ($credited[(int) $corrects->getId()] ?? 0) - $credit->getAmount();
            }
        }

        return $credited;
    }

    public function allocated(Charge $charge): int
    {
        $total = 0;
        foreach ($charge->getAllocations() as $allocation) {
            $total += $allocation->getAmount();
        }

        return $total;
    }

    /**
     * @param array<int, int>|null $credited
     */
    public function openOf(Charge $charge, ?array $credited = null): int
    {
        if ($charge->isCredit()) {
            return 0;
        }
        $credited ??= $this->credited($charge->getOrganization());

        return $charge->getAmount() - $this->allocated($charge) - ($credited[(int) $charge->getId()] ?? 0);
    }

    /**
     * @param array<int, int>|null $credited
     */
    public function stateOf(Charge $charge, ?DateTimeImmutable $today = null, ?array $credited = null): ChargeState
    {
        if ($charge->isCredit()) {
            return ChargeState::Credit;
        }
        $credited ??= $this->credited($charge->getOrganization());
        $open = $this->openOf($charge, $credited);
        $allocated = $this->allocated($charge);
        if ($open <= 0) {
            return ($credited[(int) $charge->getId()] ?? 0) > 0 && $allocated < $charge->getAmount() ? ChargeState::Settled : ChargeState::Paid;
        }
        $day = ($today ?? $this->today())->format('Y-m-d');
        if ($charge->getDueOn()->format('Y-m-d') < $day) {
            return ChargeState::Overdue;
        }

        return $allocated > 0 ? ChargeState::PartlyPaid : ChargeState::Open;
    }

    /**
     * @param list<Charge> $charges
     * @return list<array{charge: Charge, open: int, state: ChargeState}>
     */
    public function rows(Organization $organization, array $charges): array
    {
        $credited = $this->credited($organization);
        $today = $this->today();
        $rows = [];
        foreach ($charges as $charge) {
            $rows[] = ['charge' => $charge, 'open' => $this->openOf($charge, $credited), 'state' => $this->stateOf($charge, $today, $credited)];
        }

        return $rows;
    }

    /**
     * @return list<array{charge: Charge, open: int, state: ChargeState}>
     */
    public function all(Organization $organization): array
    {
        return $this->rows($organization, $this->charges->findForOrganization($organization));
    }

    /**
     * @return list<array{charge: Charge, open: int, state: ChargeState}>
     */
    public function ofMember(Member $member): array
    {
        return $member->getId() === null ? [] : $this->rows($member->getOrganization(), $this->charges->findForMember($member));
    }

    /**
     * @return list<array{charge: Charge, open: int, state: ChargeState}>
     */
    public function ofPayer(Member $payer): array
    {
        return $payer->getId() === null ? [] : $this->rows($payer->getOrganization(), $this->charges->findForPayer($payer));
    }

    /**
     * @return list<array{charge: Charge, open: int, state: ChargeState}>
     */
    public function outstandingOf(Member $payer): array
    {
        $outstanding = [];
        foreach ($this->ofPayer($payer) as $row) {
            if ($row['state']->isOutstanding()) {
                $outstanding[] = $row;
            }
        }

        return $outstanding;
    }

    /**
     * @return list<Charge>
     */
    public function ofRun(DuesRun $run): array
    {
        return $this->charges->findForRun($run);
    }

    public function hasHistory(Member $member): bool
    {
        return $member->getId() !== null && $this->charges->countForPayer($member) > 0;
    }

    public function methodFor(Member $payer, DateTimeImmutable $dueOn): PaymentMethod
    {
        $collects = $payer->getOrganization()->collectsDebits();

        return $collects && $this->mandates->usableFor($payer, $dueOn) !== null ? PaymentMethod::Debit : PaymentMethod::Transfer;
    }

    public function reference(Member $member, ?string $suffix = null): string
    {
        $organization = $member->getOrganization();
        do {
            $reference = sprintf('%s-%d-%s', $organization->getReferencePrefix(), $member->getMemberNumber(), $suffix ?? strtoupper(bin2hex(random_bytes(3))));
            $taken = $organization->getId() !== null && $this->charges->referenceExists($organization, $reference);
            if ($taken && $suffix !== null) {
                $suffix .= 'X';
            }
        } while ($taken);

        return $reference;
    }

    public function create(Member $member, ChargeKind $kind, int $amount, string $description, DateTimeImmutable $dueOn, ?string $reference = null): Charge
    {
        $payer = $member->getPayer() ?? $member;
        $charge = new Charge(
            $member,
            $payer,
            $kind,
            $reference ?? $this->reference($member),
            mb_substr($description, 0, 140),
            $amount,
            $dueOn,
            $this->methodFor($payer, $dueOn),
            $this->clock->now(),
        );
        $this->entityManager->persist($charge);

        return $charge;
    }

    public function createManual(Member $member, ChargeKind $kind, int $amount, string $description, DateTimeImmutable $dueOn, ?User $actor): Charge
    {
        $charge = $this->create($member, $kind, $amount, $description, $dueOn);
        $this->entityManager->flush();
        $this->log(FinanceChanged::CHARGE_CREATED, $charge, $actor);

        return $charge;
    }

    /**
     * @return list<TranslatableMessage>
     */
    public function creditViolations(Charge $charge, int $amount): array
    {
        if ($charge->isCredit()) {
            return [new TranslatableMessage('association_admin_charges.violation_credit_of_credit')];
        }
        if ($amount <= 0 || $amount > $this->openOf($charge)) {
            return [new TranslatableMessage('association_admin_charges.violation_credit_amount')];
        }

        return [];
    }

    public function credit(Charge $charge, int $amount, string $reason, ?User $actor): Charge
    {
        $credit = new Charge(
            $charge->getMember(),
            $charge->getPayer(),
            ChargeKind::Credit,
            $this->reference($charge->getMember()),
            mb_substr($reason, 0, 140),
            -$amount,
            $this->today(),
            $charge->getMethod(),
            $this->clock->now(),
        );
        $credit->setCorrects($charge);
        $credit->setNote(mb_substr($reason, 0, 191));
        $this->entityManager->persist($credit);
        $this->entityManager->flush();
        $this->log(FinanceChanged::CHARGE_CREDITED, $charge, $actor);

        return $credit;
    }

    public function allocate(
        Charge $charge,
        int $amount,
        DateTimeImmutable $bookedOn,
        AllocationSource $source,
        ?BankEntry $entry = null,
        ?Debit $debit = null,
    ): Allocation {
        $allocation = new Allocation($charge, $amount, $bookedOn, $source, $this->clock->now());
        $allocation->setEntry($entry);
        $allocation->setDebit($debit);
        $this->entityManager->persist($allocation);

        return $allocation;
    }

    /**
     * @return list<TranslatableMessage>
     */
    public function paymentViolations(Charge $charge, int $amount): array
    {
        if ($charge->isCredit() || $amount <= 0) {
            return [new TranslatableMessage('association_admin_charges.violation_payment_amount')];
        }

        return [];
    }

    public function receiveByHand(Charge $charge, int $amount, DateTimeImmutable $bookedOn, ?string $note, ?User $actor): Allocation
    {
        $allocation = $this->allocate($charge, $amount, $bookedOn, AllocationSource::Hand);
        $allocation->setNote($note === null ? null : mb_substr($note, 0, 191));
        $this->entityManager->flush();
        $this->log(FinanceChanged::PAYMENT_RECORDED, $charge, $actor);

        return $allocation;
    }

    public function log(string $change, Charge $charge, ?User $actor): void
    {
        $this->activity->log(FinanceChanged::TYPE, $actor, [
            'change' => $change,
            'id' => (int) $charge->getId(),
            'member_number' => $charge->getMember()->getMemberNumber(),
        ]);
    }
}
