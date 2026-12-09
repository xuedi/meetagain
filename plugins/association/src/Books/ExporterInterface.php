<?php declare(strict_types=1);

namespace Plugin\Association\Books;

use DateTimeImmutable;
use Plugin\Association\Entity\Booking;
use Plugin\Association\Entity\Organization;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\Translation\TranslatableMessage;

#[AutoconfigureTag]
interface ExporterInterface
{
    public function getKey(): string;

    public function getLabel(): string;

    /**
     * @param list<Booking> $bookings
     * @return list<TranslatableMessage>
     */
    public function refusals(Organization $organization, DateTimeImmutable $from, DateTimeImmutable $through, array $bookings): array;

    /**
     * @param list<Booking> $bookings
     */
    public function export(Organization $organization, DateTimeImmutable $from, DateTimeImmutable $through, array $bookings, bool $fixed): ExportFile;
}
