<?php declare(strict_types=1);

namespace Plugin\Association\Import;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * One source product's export: the headers it writes, how to recognise them, and the quirks to smooth before the
 * mapping. Profiles form a first-match chain by priority; the generic profile matches every table and comes last.
 * Vocabulary keys and header lists are headers as Table::keys() returns them.
 */
#[AutoconfigureTag]
interface ProfileInterface
{
    public function getKey(): string;

    public function getLabel(): string;

    public function matches(Table $table): bool;

    /**
     * @return array<string, Field>
     */
    public function vocabulary(): array;

    public function normalise(Table $table): Table;
}
