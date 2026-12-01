<?php declare(strict_types=1);

namespace Plugin\Association\Tests\Unit\Timeline\Source;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Office;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\Term;
use Plugin\Association\Repository\TermRepository;
use Plugin\Association\Service\OfficeService;
use Plugin\Association\Timeline\Entry;
use Plugin\Association\Timeline\Source\TermSource;

class TermSourceTest extends TestCase
{
    public function testATermEntersOnItsStartAndLeavesOnItsLastDay(): void
    {
        // Arrange
        $term = $this->term('2024-03-15');
        $source = $this->source($term, new DateTimeImmutable('2026-03-14'));

        // Act
        $entries = $source->entries($term->getOffice()->getOrganization(), new DateTimeImmutable('2024-11-30'), new DateTimeImmutable('2026-11-30'));

        // Assert
        static::assertSame(
            [
                '2024-03-15' => 'association_membership.timeline_term_started',
                '2026-03-14' => 'association_membership.timeline_term_ended',
            ],
            $this->keyed($entries),
        );
    }

    public function testAnOpenOrHeldOverTermHasNoLeavingEntry(): void
    {
        // Arrange
        $term = $this->term('2023-03-17');
        $source = $this->source($term, null);

        // Act
        $entries = $source->entries($term->getOffice()->getOrganization(), new DateTimeImmutable('2024-11-30'), new DateTimeImmutable('2026-11-30'));

        // Assert
        static::assertSame(['2023-03-17' => 'association_membership.timeline_term_started'], $this->keyed($entries));
    }

    public function testALastDayStillAheadIsNotReportedYet(): void
    {
        // Arrange
        $term = $this->term('2025-03-21');
        $source = $this->source($term, new DateTimeImmutable('2027-03-19'));

        // Act
        $entries = $source->entries($term->getOffice()->getOrganization(), new DateTimeImmutable('2024-11-30'), new DateTimeImmutable('2026-11-30'));

        // Assert
        static::assertSame(['2025-03-21' => 'association_membership.timeline_term_started'], $this->keyed($entries));
    }

    private function source(Term $term, ?DateTimeImmutable $lastDay): TermSource
    {
        $terms = $this->createStub(TermRepository::class);
        $terms->method('findForOrganization')->willReturn([$term]);
        $offices = $this->createStub(OfficeService::class);
        $offices->method('lastDayOf')->willReturn($lastDay);

        return new TermSource($terms, $offices);
    }

    private function term(string $startsOn): Term
    {
        $organization = new Organization('7', new DateTimeImmutable('2020-01-01'));
        $member = new Member($organization, 1, new DateTimeImmutable('2020-01-01'));

        return new Term(
            new Office($organization, new DateTimeImmutable('2020-01-01')),
            $member,
            new DateTimeImmutable($startsOn),
            new DateTimeImmutable('2020-01-01'),
        );
    }

    /**
     * @param list<Entry> $entries
     * @return array<string, string>
     */
    private function keyed(array $entries): array
    {
        $keyed = [];
        foreach ($entries as $entry) {
            $keyed[$entry->date->format('Y-m-d')] = $entry->message->getMessage();
        }

        return $keyed;
    }
}
