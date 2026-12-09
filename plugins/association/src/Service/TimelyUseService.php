<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Activity\ActivityService;
use App\Entity\User;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Activity\Messages\BooksChanged;
use Plugin\Association\Books\FiscalYear;
use Plugin\Association\Books\TimelyUseRules;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\Reserve;
use Plugin\Association\Entity\ReserveMovement;
use Plugin\Association\Entity\Resolution;
use Plugin\Association\Jurisdiction\LegalValue;
use Plugin\Association\Repository\BookingRepository;
use Plugin\Association\Repository\ReserveMovementRepository;
use Plugin\Association\Repository\ReserveRepository;
use Plugin\Association\Repository\ResolutionRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Translation\TranslatableMessage;

readonly class TimelyUseService
{
    public function __construct(
        private ReserveRepository $reserves,
        private ReserveMovementRepository $movements,
        private ResolutionRepository $resolutions,
        private BookingRepository $bookings,
        private ChartService $chart,
        private BylawsService $bylaws,
        private LegalValues $legalValues,
        private ActivityService $activity,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {}

    public function rules(Organization $organization): ?TimelyUseRules
    {
        return $this->bylaws->rulebook($organization)->timelyUse();
    }

    public function threshold(Organization $organization, FiscalYear $year): ?LegalValue
    {
        $rules = $this->rules($organization);

        return $rules === null ? null : $this->legalValues->valueOn($organization->getJurisdiction(), $rules->thresholdKey, $year->start);
    }

    public function applies(Organization $organization, FiscalYear $year): bool
    {
        $threshold = $this->threshold($organization, $year);

        return $threshold !== null && $this->flows($organization, $year)['income'] > $threshold->value;
    }

    /**
     * @return list<Reserve>
     */
    public function reserves(Organization $organization): array
    {
        return $this->reserves->findForOrganization($organization);
    }

    public function findReserve(Organization $organization, int $id): ?Reserve
    {
        return $this->reserves->findOneOfOrganization($organization, $id);
    }

    public function draftReserve(Organization $organization): Reserve
    {
        $kinds = $this->rules($organization)?->reserveKinds ?? [];

        return new Reserve($organization, $kinds[0] ?? '', '', $this->clock->now());
    }

    public function saveReserve(Reserve $reserve): void
    {
        $this->entityManager->persist($reserve);
        $this->entityManager->flush();
    }

    /**
     * @return list<ReserveMovement>
     */
    public function movementsOf(Reserve $reserve): array
    {
        return $this->movements->findForReserve($reserve);
    }

    public function balanceOf(Reserve $reserve): int
    {
        $balance = 0;
        foreach ($this->movementsOf($reserve) as $movement) {
            $balance += $movement->getAmount();
        }

        return $balance;
    }

    /**
     * @return array<int, string> resolution id => register number and wording, for the board's decision on a reserve
     */
    public function resolutionChoices(Organization $organization): array
    {
        $choices = [];
        foreach ($this->resolutions->findRegister($organization, null, null, null) as $resolution) {
            $choices[(int) $resolution->getId()] = sprintf('%s - %s', (string) $resolution->registerNumber(), mb_substr($resolution->getWording(), 0, 80));
        }

        return $choices;
    }

    public function findResolution(Organization $organization, int $id): ?Resolution
    {
        foreach ($this->resolutions->findRegister($organization, null, null, null) as $resolution) {
            if ($resolution->getId() === $id) {
                return $resolution;
            }
        }

        return null;
    }

    /**
     * @return list<TranslatableMessage>
     */
    public function movementViolations(Reserve $reserve, int $amount): array
    {
        if ($amount === 0) {
            return [new TranslatableMessage('association_admin_timely_use.violation_zero')];
        }
        if ($amount < 0 && ($this->balanceOf($reserve) + $amount) < 0) {
            return [new TranslatableMessage('association_admin_timely_use.violation_release_over_balance')];
        }

        return [];
    }

    public function move(Reserve $reserve, FiscalYear $year, int $amount, ?Resolution $resolution, ?string $note, ?User $actor): ReserveMovement
    {
        $movement = new ReserveMovement($reserve, $year->start, $amount, (string) $actor?->getName(), $this->clock->now());
        $movement->setResolution($resolution);
        $movement->setNote($note);
        $this->entityManager->persist($movement);
        $this->entityManager->flush();
        $this->activity->log(BooksChanged::TYPE, $actor, ['change' => BooksChanged::RESERVE_MOVED, 'id' => (int) $reserve->getId()]);

        return $movement;
    }

    public function freeReserveLimit(Organization $organization, FiscalYear $year): ?int
    {
        $rules = $this->rules($organization);
        if ($rules === null) {
            return null;
        }
        $assetsResult = 0;
        $otherIncome = 0;
        $assetSphere = $this->chart->spheres($organization)[1] ?? null;
        foreach ($this->bookings->findInRange($organization, $year->start, $year->end) as $booking) {
            $category = $booking->getCategory();
            if ($category === null) {
                continue;
            }
            if ($booking->getSphere() === $assetSphere) {
                $assetsResult += $booking->getAmount();
            } elseif ($category->isIncome()) {
                $otherIncome += $booking->getAmount();
            }
        }

        return intdiv(max(0, $assetsResult), $rules->freeReserveAssetDivisor) + intdiv(max(0, $otherIncome) * $rules->freeReserveOtherPercent, 100);
    }

    public function freeReserveAllocated(Organization $organization, FiscalYear $year): int
    {
        $kind = $this->rules($organization)?->freeReserveKind;
        $total = 0;
        foreach ($this->movements->findForOrganization($organization) as $movement) {
            if ($movement->getReserve()->getKind() === $kind && $movement->getAmount() > 0 && $year->contains($movement->getFiscalYearStart())) {
                $total += $movement->getAmount();
            }
        }

        return $total;
    }

    /**
     * @return array{year: FiscalYear, applies: bool, threshold: ?LegalValue, income: int, spending: int, allocated: int, released: int, origins: list<array{label: string, inflow: int, remaining: int, deadline: DateTimeImmutable, state: string}>}
     */
    public function account(Organization $organization, FiscalYear $year): array
    {
        $spendingYears = $this->rules($organization)?->spendingYears ?? 2;
        $first = $this->firstYear($organization, $year);
        $queue = [];
        $current = $first;
        $flows = ['income' => 0, 'spending' => 0, 'allocated' => 0, 'released' => 0];
        while ($current->start <= $year->start) {
            $flows = $this->flows($organization, $current);
            $queue[] = [
                'label' => $current->label(),
                'inflow' => $flows['income'] + $flows['released'],
                'remaining' => $flows['income'] + $flows['released'],
                'deadline' => $current->end->modify(sprintf('+%d years', $spendingYears)),
            ];
            $use = $flows['spending'] + $flows['allocated'];
            foreach ($queue as $index => $origin) {
                if ($use <= 0) {
                    break;
                }
                $taken = min($use, $origin['remaining']);
                $queue[$index]['remaining'] -= $taken;
                $use -= $taken;
            }
            $current = new FiscalYear($current->end->modify('+1 day'), $current->end->modify('+1 year'));
        }
        $origins = [];
        foreach ($queue as $origin) {
            if ($origin['remaining'] <= 0) {
                continue;
            }
            $state = 'ok';
            if ($origin['deadline'] < $year->start) {
                $state = 'overdue';
            } elseif ($origin['deadline'] <= $year->end) {
                $state = 'due';
            }
            $origins[] = [...$origin, 'state' => $state];
        }

        return [
            'year' => $year,
            'applies' => $this->applies($organization, $year),
            'threshold' => $this->threshold($organization, $year),
            ...$flows,
            'origins' => $origins,
        ];
    }

    /**
     * @return array{income: int, spending: int, allocated: int, released: int}
     */
    private function flows(Organization $organization, FiscalYear $year): array
    {
        $income = 0;
        $spending = 0;
        foreach ($this->bookings->findInRange($organization, $year->start, $year->end) as $booking) {
            $category = $booking->getCategory();
            if ($category === null) {
                continue;
            }
            if ($category->isIncome()) {
                $income += $booking->getAmount();
            } else {
                $spending -= $booking->getAmount();
            }
        }
        $allocated = 0;
        $released = 0;
        foreach ($this->movements->findForOrganization($organization) as $movement) {
            if (!$year->contains($movement->getFiscalYearStart())) {
                continue;
            }
            if ($movement->getAmount() > 0) {
                $allocated += $movement->getAmount();
            } else {
                $released -= $movement->getAmount();
            }
        }

        return ['income' => $income, 'spending' => $spending, 'allocated' => $allocated, 'released' => $released];
    }

    private function firstYear(Organization $organization, FiscalYear $year): FiscalYear
    {
        $first = $year;
        $bookings = $this->bookings->findInRange($organization, null, $year->end);
        if ($bookings !== []) {
            $earliest = $this->chart->fiscalYear($organization, $bookings[0]->getBookedOn());
            $first = $earliest->start < $year->start ? $earliest : $year;
        }
        return $first;
    }
}
