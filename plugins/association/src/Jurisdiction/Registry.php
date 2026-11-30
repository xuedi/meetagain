<?php declare(strict_types=1);

namespace Plugin\Association\Jurisdiction;

use Plugin\Association\Jurisdiction\Rulebook\Neutral;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final readonly class Registry
{
    /**
     * @param iterable<RulebookInterface> $rulebooks
     */
    public function __construct(
        #[AutowireIterator(RulebookInterface::class)]
        private iterable $rulebooks,
        private Neutral $neutral,
    ) {}

    public function for(string $jurisdiction): RulebookInterface
    {
        return $this->find($jurisdiction) ?? $this->neutral;
    }

    public function isKnown(string $jurisdiction): bool
    {
        return $this->find($jurisdiction) !== null;
    }

    /**
     * @return array<string, string> label translation key => jurisdiction
     */
    public function choices(): array
    {
        $choices = [];
        foreach ($this->rulebooks as $rulebook) {
            $choices[$rulebook->getLabel()] = $rulebook->getJurisdiction();
        }

        return $choices;
    }

    private function find(string $jurisdiction): ?RulebookInterface
    {
        foreach ($this->rulebooks as $rulebook) {
            if ($rulebook->getJurisdiction() === $jurisdiction) {
                return $rulebook;
            }
        }

        return null;
    }
}
