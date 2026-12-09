<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Activity\ActivityService;
use App\Entity\User;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Activity\Messages\BooksChanged;
use Plugin\Association\Entity\LegalValueAddition;
use Plugin\Association\Jurisdiction\LegalUnit;
use Plugin\Association\Jurisdiction\LegalValue;
use Plugin\Association\Jurisdiction\Registry;
use Plugin\Association\Repository\LegalValueAdditionRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Service\ResetInterface;

class LegalValues implements ResetInterface
{
    /**
     * @var array<string, list<LegalValue>>
     */
    private array $memo = [];

    public function __construct(
        private readonly Registry $registry,
        private readonly LegalValueAdditionRepository $additions,
        private readonly ActivityService $activity,
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
    ) {}

    public function reset(): void
    {
        $this->memo = [];
    }

    /**
     * @return list<LegalValue> shipped and stored values, by key and valid-from day
     */
    public function all(string $jurisdiction): array
    {
        if (isset($this->memo[$jurisdiction])) {
            return $this->memo[$jurisdiction];
        }
        $units = $this->keys($jurisdiction);
        $values = $this->registry->for($jurisdiction)->legalValues();
        foreach ($this->additions->findForJurisdiction($jurisdiction) as $addition) {
            $unit = $units[$addition->getLegalKey()] ?? null;
            if ($unit !== null) {
                $values[] = new LegalValue($addition->getLegalKey(), $addition->getValidFrom(), $addition->getValue(), $unit, true);
            }
        }
        usort($values, static fn(LegalValue $a, LegalValue $b): int => [$a->key, $a->validFrom, $a->stored] <=> [$b->key, $b->validFrom, $b->stored]);
        $this->memo[$jurisdiction] = $values;

        return $values;
    }

    public function valueOn(string $jurisdiction, string $key, DateTimeImmutable $day): ?LegalValue
    {
        $day = $day->setTime(0, 0);
        $found = null;
        foreach ($this->all($jurisdiction) as $value) {
            if ($value->key === $key && $value->validFrom <= $day) {
                $found = $value;
            }
        }

        return $found;
    }

    /**
     * @return array<string, LegalUnit>
     */
    public function keys(string $jurisdiction): array
    {
        $keys = [];
        foreach ($this->registry->for($jurisdiction)->legalValues() as $value) {
            $keys[$value->key] = $value->unit;
        }

        return $keys;
    }

    /**
     * @return list<TranslatableMessage>
     */
    public function additionViolations(string $jurisdiction, string $key, DateTimeImmutable $validFrom, int $value): array
    {
        if (!isset($this->keys($jurisdiction)[$key])) {
            return [new TranslatableMessage('association_admin_legal_values.violation_unknown_key')];
        }
        $violations = [];
        if ($value < 0) {
            $violations[] = new TranslatableMessage('association_admin_legal_values.violation_value');
        }
        foreach ($this->all($jurisdiction) as $existing) {
            if ($existing->key === $key && !$existing->stored && $existing->validFrom >= $validFrom->setTime(0, 0)) {
                $violations[] = new TranslatableMessage('association_admin_legal_values.violation_not_later');
                break;
            }
        }

        return $violations;
    }

    public function add(string $jurisdiction, string $key, DateTimeImmutable $validFrom, int $value, ?string $note, ?User $actor): void
    {
        $addition = new LegalValueAddition($jurisdiction, $key, $validFrom, $value, $note, (string) $actor?->getName(), $this->clock->now());
        $this->entityManager->persist($addition);
        $this->entityManager->flush();
        $this->reset();
        $this->activity->log(BooksChanged::TYPE, $actor, ['change' => BooksChanged::LEGAL_VALUE_ADDED, 'id' => (int) $addition->getId()]);
    }
}
