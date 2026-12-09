<?php declare(strict_types=1);

namespace Plugin\Association\Import\Profile;

use Plugin\Association\Import\Field;
use Plugin\Association\Import\Table;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: 30)]
final readonly class EasyVerein extends Generic
{
    private const array SIGNATURE = ['mitgliedsnummer des zugehörigen mitglieds', 'gruppenkürzel (aktive posten)'];
    private const array HEADERS = [
        'privat e-mail' => Field::Email,
        'e-mail privat' => Field::Email,
        'mobil privat' => Field::Mobile,
        'gruppenkürzel (aktive posten)' => Field::MembershipType,
    ];

    public function getKey(): string
    {
        return 'easyverein';
    }

    public function matches(Table $table): bool
    {
        return $this->hasHeader($table, self::SIGNATURE);
    }

    public function vocabulary(): array
    {
        return [...parent::vocabulary(), ...self::FINANCE_VOCABULARY, ...self::HEADERS];
    }

    public function normalise(Table $table): Table
    {
        return $this->mergeRepeatedMembers($table);
    }
}
