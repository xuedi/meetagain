<?php declare(strict_types=1);

namespace Plugin\Association\Tests\Unit\Timeline\Source;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Plugin\Association\Entity\ExitReason;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Repository\MemberRepository;
use Plugin\Association\Timeline\Entry;
use Plugin\Association\Timeline\Source\MemberSource;

class MemberSourceTest extends TestCase
{
    private Organization $organization;

    protected function setUp(): void
    {
        $this->organization = new Organization('7', new DateTimeImmutable('2020-01-01'));
    }

    public function testAListedMemberIsWelcomedAndCongratulatedOnEachAnniversary(): void
    {
        // Arrange
        $member = $this->member(1, '2001-05-01', listed: true);

        // Act
        $entries = $this->source([$member])->entries($this->organization, new DateTimeImmutable('2001-01-01'), new DateTimeImmutable('2026-11-30'));

        // Assert
        $expected = ['2001-05-01' => 'association_membership.timeline_welcome'];
        foreach (MemberSource::ANNIVERSARY_YEARS as $years) {
            $expected[sprintf('%d-05-01', 2001 + $years)] = 'association_membership.timeline_anniversary';
        }
        static::assertSame($expected, $this->keyed($entries));
    }

    public function testAMemberWithoutConsentIsNeverNamed(): void
    {
        // Arrange
        $member = $this->member(1, '2026-01-12', listed: false);

        // Act
        $entries = $this->source([$member])->entries($this->organization, new DateTimeImmutable('2025-01-01'), new DateTimeImmutable('2026-11-30'));

        // Assert
        static::assertSame([], $entries);
    }

    public function testAMemberWhoGaveNoticeIsNotCelebrated(): void
    {
        // Arrange
        $member = $this->member(1, '2016-03-01', listed: true);
        $member->recordNotice(new DateTimeImmutable('2026-10-01'), new DateTimeImmutable('2027-12-31'));
        $expelled = $this->member(2, '2016-03-01', listed: true);
        $expelled->recordExit(new DateTimeImmutable('2026-12-31'), ExitReason::Expelled);

        // Act
        $entries = $this->source([$member, $expelled])->entries($this->organization, new DateTimeImmutable('2025-01-01'), new DateTimeImmutable('2026-11-30'));

        // Assert
        static::assertSame([], $entries);
    }

    /**
     * @param list<Member> $members
     */
    private function source(array $members): MemberSource
    {
        $repository = $this->createStub(MemberRepository::class);
        $repository->method('findCurrent')->willReturn($members);

        return new MemberSource($repository);
    }

    private function member(int $number, string $joinedOn, bool $listed): Member
    {
        $member = new Member($this->organization, $number, new DateTimeImmutable('2020-01-01'));
        $member->setFirstName('Erika');
        $member->setLastName('Muster');
        $member->setJoinedOn(new DateTimeImmutable($joinedOn));
        $member->setListingConsentOn($listed ? new DateTimeImmutable('2026-03-20') : null);

        return $member;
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
