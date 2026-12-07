<?php declare(strict_types=1);

namespace Plugin\Association\Import\Profile;

use Plugin\Association\Import\Field;
use Plugin\Association\Import\Table;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: 10)]
final readonly class MeinVerein extends Generic
{
    private const array SIGNATURE = ['straße & hausnummer', 'mitglied seit'];
    private const array HEADERS = [
        'straße & hausnummer' => Field::Street,
        'e-mail (privat)' => Field::Email,
        'telefon (privat)' => Field::Phone,
        'mobil (privat)' => Field::Mobile,
    ];

    public function getKey(): string
    {
        return 'meinverein';
    }

    public function matches(Table $table): bool
    {
        return $this->hasHeader($table, self::SIGNATURE);
    }

    public function vocabulary(): array
    {
        return [...parent::vocabulary(), ...self::FINANCE_VOCABULARY, ...self::HEADERS];
    }
}
