<?php declare(strict_types=1);

namespace Plugin\Association\Import\Profile;

use Plugin\Association\Import\Field;
use Plugin\Association\Import\Table;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: 20)]
final readonly class Dfbnet extends Generic
{
    private const array SIGNATURE = ['mitglieds-nr', 'mitglieds-nr.', 'abteilung_1'];
    private const array HEADERS = [
        'abteilung_1' => Field::MembershipType,
        'eintritt verein' => Field::JoinedOn,
        'austritt verein' => Field::ExitOn,
        'telefon mobil' => Field::Mobile,
    ];

    public function getKey(): string
    {
        return 'dfbnet';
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
