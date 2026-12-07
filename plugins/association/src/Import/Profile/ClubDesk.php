<?php declare(strict_types=1);

namespace Plugin\Association\Import\Profile;

use Plugin\Association\Import\Field;
use Plugin\Association\Import\Table;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: 40)]
final readonly class ClubDesk extends Generic
{
    private const array BOOKKEEPING = ['[id]', '[zuletzt geändert am]', '[zuletzt geändert von]'];
    private const array HEADERS = [
        'e-mail privat' => Field::Email,
        'mobil privat' => Field::Mobile,
        'mitglied-nr.' => Field::MemberNumber,
        'kategorie' => Field::MembershipType,
    ];

    public function getKey(): string
    {
        return 'clubdesk';
    }

    public function matches(Table $table): bool
    {
        return $this->hasHeader($table, self::BOOKKEEPING);
    }

    public function vocabulary(): array
    {
        return [...parent::vocabulary(), ...self::FINANCE_VOCABULARY, ...self::HEADERS];
    }

    public function normalise(Table $table): Table
    {
        return $this->withoutColumns($table, self::BOOKKEEPING);
    }
}
