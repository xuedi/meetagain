<?php declare(strict_types=1);

namespace Plugin\Association\Tests\Unit\Service;

use App\Activity\ActivityService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Plugin\Association\Entity\Bylaws;
use Plugin\Association\Entity\ExitReason;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Office;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\Term;
use Plugin\Association\Entity\TermEndReason;
use Plugin\Association\Entity\TermState;
use Plugin\Association\Jurisdiction\NoticeCalendar;
use Plugin\Association\Jurisdiction\Parameters;
use Plugin\Association\Jurisdiction\Registry;
use Plugin\Association\Jurisdiction\Representation;
use Plugin\Association\Jurisdiction\Rulebook\German;
use Plugin\Association\Jurisdiction\Rulebook\Neutral;
use Plugin\Association\Jurisdiction\VoteArithmetic;
use Plugin\Association\Repository\BylawsRepository;
use Plugin\Association\Repository\MemberRepository;
use Plugin\Association\Repository\OfficeRepository;
use Plugin\Association\Repository\TermRepository;
use Plugin\Association\Service\BylawsService;
use Plugin\Association\Service\OfficeService;
use ReflectionProperty;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Translation\TranslatableMessage;

class OfficeServiceTest extends TestCase
{
    private Organization $organization;

    private int $nextNumber = 1;

    protected function setUp(): void
    {
        $this->organization = new Organization('7', new DateTimeImmutable('2020-01-01'));
        $this->organization->setJurisdiction(German::JURISDICTION);
    }

    /** @return iterable<string, array{bool, string, ?string, ?string, ?string, TermState}> */
    public static function stateProvider(): iterable
    {
        yield 'a start after today is upcoming' => [false, '2026-12-01', null, null, null, TermState::Upcoming];
        yield 'a started term without an end is current' => [false, '2024-03-15', null, null, null, TermState::Current];
        yield 'the planned end itself is still in office' => [false, '2024-03-15', '2026-11-30', null, null, TermState::Current];
        yield 'past its planned end with holdover it is held over' => [true, '2023-03-17', '2026-03-20', null, null, TermState::HeldOver];
        yield 'past its planned end without holdover it ended' => [false, '2023-03-17', '2026-03-20', null, null, TermState::Ended];
        yield 'an explicit end in the past ended it' => [true, '2023-03-17', null, '2026-11-29', null, TermState::Ended];
        yield 'an explicit end today is still in office' => [true, '2023-03-17', null, '2026-11-30', null, TermState::Current];
        yield 'the holder left the association' => [true, '2023-03-17', null, null, '2026-06-30', TermState::Ended];
        yield 'a holder who is leaving stays in office' => [true, '2023-03-17', null, null, '2027-12-31', TermState::Current];
    }

    #[DataProvider('stateProvider')]
    public function testATermIsReadFromItsDates(
        bool $holdover,
        string $startsOn,
        ?string $plannedEnd,
        ?string $endedOn,
        ?string $exitOn,
        TermState $expected,
    ): void {
        // Arrange
        $office = $this->office(1);
        $term = $this->term($office, $startsOn, $plannedEnd);
        if ($endedOn !== null) {
            $term->end(new DateTimeImmutable($endedOn), TermEndReason::Resigned);
        }
        if ($exitOn !== null) {
            $term->getMember()->recordExit(new DateTimeImmutable($exitOn), ExitReason::Other);
        }
        $service = $this->service([$term], [$this->bylaws('2020-01-01', $holdover)]);

        // Act
        $state = $service->state($term);

        // Assert
        static::assertSame($expected, $state);
    }

    /** @return iterable<string, array{bool, ?string, ?string, ?string}> */
    public static function lastDayProvider(): iterable
    {
        yield 'an open term has no last day' => [false, null, null, null];
        yield 'a held-over term has no last day' => [true, '2026-03-20', null, null];
        yield 'without holdover the planned end is the last day' => [false, '2026-03-20', null, '2026-03-20'];
        yield 'an explicit end before the planned end wins' => [true, '2027-03-19', '2026-01-31', '2026-01-31'];
    }

    #[DataProvider('lastDayProvider')]
    public function testTheLastDayOfATermIsItsEarliestEnd(bool $holdover, ?string $plannedEnd, ?string $endedOn, ?string $expected): void
    {
        // Arrange
        $term = $this->term($this->office(1), '2023-03-17', $plannedEnd);
        if ($endedOn !== null) {
            $term->end(new DateTimeImmutable($endedOn), TermEndReason::Resigned);
        }
        $service = $this->service([$term], [$this->bylaws('2020-01-01', $holdover)]);

        // Act
        $lastDay = $service->lastDayOf($term);

        // Assert
        static::assertSame($expected, $lastDay?->format('Y-m-d'));
    }

    public function testHoldoverIsReadFromTheBylawsInForceOnThePlannedEnd(): void
    {
        // Arrange
        $office = $this->office(1);
        $underOld = $this->term($office, '2023-03-17', '2026-05-01');
        $underNew = $this->term($office, '2023-03-17', '2026-07-01');
        $service = $this->service([$underOld, $underNew], [$this->bylaws('2020-01-01', false), $this->bylaws('2026-06-01', true)]);

        // Act
        $old = $service->state($underOld);
        $new = $service->state($underNew);

        // Assert
        static::assertSame(TermState::Ended, $old);
        static::assertSame(TermState::HeldOver, $new);
    }

    /** @return iterable<string, array{int, list<array{0: string, 1: ?string}>, string, ?string, bool, bool}> */
    public static function seatProvider(): iterable
    {
        yield 'one seat, held by an open term' => [1, [['2024-03-15', null]], '2026-12-01', null, false, true];
        yield 'one seat, the open term is succeeded' => [1, [['2024-03-15', null]], '2026-12-01', null, true, false];
        yield 'one seat, back to back without a shared day' => [1, [['2024-03-15', '2026-03-19']], '2026-03-20', null, false, false];
        yield 'one seat, sharing the last day' => [1, [['2024-03-15', '2026-03-20']], '2026-03-20', null, false, true];
        yield 'two seats, one taken' => [2, [['2024-03-15', null]], '2026-12-01', null, false, false];
        yield 'two seats, both taken' => [2, [['2024-03-15', null], ['2025-03-21', null]], '2026-12-01', null, false, true];
        yield 'two seats, taken one after the other' => [
            2,
            [
                ['2024-03-15', '2025-03-20'],
                ['2025-03-21', null],
            ],
            '2024-06-01',
            '2025-12-31',
            false,
            false,
        ];
        yield 'one seat, a later term inside the new one' => [1, [['2027-01-01', null]], '2026-12-01', '2027-06-30', false, true];
    }

    /**
     * @param list<array{0: string, 1: ?string}> $existing
     */
    #[DataProvider('seatProvider')]
    public function testAnAppointmentNeverExceedsTheSeats(
        int $seats,
        array $existing,
        string $startsOn,
        ?string $plannedEnd,
        bool $succeedFirst,
        bool $refused,
    ): void {
        // Arrange
        $office = $this->office(1, $seats);
        $terms = [];
        foreach ($existing as [$start, $end]) {
            $terms[] = $this->term($office, $start, $end);
        }
        $new = $this->term($office, $startsOn, $plannedEnd);
        $service = $this->service($terms, [$this->bylaws('2020-01-01', false)]);

        // Act
        $violations = $service->appointViolations($new, $succeedFirst ? $terms[0] : null);

        // Assert
        static::assertSame($refused, in_array('association_admin_offices.violation_seats', $this->keys($violations), true));
    }

    public function testAMemberCannotHoldTheSameOfficeTwiceAtOnce(): void
    {
        // Arrange
        $office = $this->office(1, 2);
        $existing = $this->term($office, '2024-03-15', null);
        $again = $this->draft($office, $existing->getMember(), '2026-12-01');
        $service = $this->service([$existing], [$this->bylaws('2020-01-01', false)]);

        // Act
        $violations = $service->appointViolations($again, null);

        // Assert
        static::assertSame(['association_admin_offices.violation_holds_already'], $this->keys($violations));
    }

    public function testAHolderMustBeAMemberOnTheStartDate(): void
    {
        // Arrange
        $office = $this->office(1);
        $term = $this->term($office, '2026-12-01', null);
        $term->getMember()->setJoinedOn(new DateTimeImmutable('2027-01-01'));
        $service = $this->service([], [$this->bylaws('2020-01-01', false)]);

        // Act
        $violations = $service->appointViolations($term, null);

        // Assert
        static::assertSame(['association_admin_offices.violation_holder_not_member'], $this->keys($violations));
    }

    /** @return iterable<string, array{Representation, int, int, ?string, array<string, int>, list<string>}> */
    public static function representationProvider(): iterable
    {
        yield 'majority of three' => [Representation::Majority, 2, 3, 'representation_majority', ['%count%' => 3, '%needed%' => 2], []];
        yield 'majority of four' => [Representation::Majority, 2, 4, 'representation_majority', ['%count%' => 4, '%needed%' => 3], []];
        yield 'each alone' => [Representation::Individual, 2, 3, 'representation_individual', ['%count%' => 3], []];
        yield 'two of three together' => [Representation::Joint, 2, 3, 'representation_joint', ['%count%' => 3, '%needed%' => 2], []];
        yield 'one board member' => [Representation::Joint, 2, 1, 'representation_single', [], ['warning_joint_exceeds']];
        yield 'nobody in office' => [Representation::Majority, 2, 0, null, [], ['warning_no_board_holder']];
        yield 'three required, two in office' => [
            Representation::Joint,
            3,
            2,
            'representation_joint',
            ['%count%' => 2, '%needed%' => 3],
            ['warning_joint_exceeds'],
        ];
    }

    /**
     * @param array<string, int> $parameters
     * @param list<string> $warnings
     */
    #[DataProvider('representationProvider')]
    public function testTheRepresentationIsSummarisedFromTheBoardInOffice(
        Representation $representation,
        int $signatories,
        int $holders,
        ?string $expected,
        array $parameters,
        array $warnings,
    ): void {
        // Arrange
        $board = $this->office(1, 5);
        $board->setBoard(true);
        $extended = $this->office(2, 2);
        $terms = [$this->term($extended, '2024-03-15', null)];
        for ($i = 0; $i < $holders; ++$i) {
            $terms[] = $this->term($board, '2024-03-15', null);
        }
        $service = $this->service($terms, [$this->bylaws('2020-01-01', false, $representation, $signatories)], [$board, $extended]);

        // Act
        $summary = $service->representation($this->organization);
        $found = $service->warnings($this->organization);

        // Assert
        static::assertSame($expected === null ? null : 'association_admin_offices.' . $expected, $summary?->getMessage());
        static::assertSame($parameters, $summary?->getParameters() ?? []);
        static::assertSame(array_map(static fn(string $key): string => 'association_admin_offices.' . $key, $warnings), $this->keys($found));
    }

    public function testWithoutABoardOfficeNobodyRepresentsTheAssociation(): void
    {
        // Arrange
        $office = $this->office(1);
        $service = $this->service([$this->term($office, '2024-03-15', null)], [], [$office]);

        // Act
        $warnings = $service->warnings($this->organization);

        // Assert
        static::assertSame(['association_admin_offices.warning_no_board_office'], $this->keys($warnings));
    }

    /**
     * @param list<Term> $terms
     * @param list<Bylaws> $versions
     * @param list<Office> $offices
     */
    private function service(array $terms, array $versions, array $offices = []): OfficeService
    {
        $termRepository = $this->createStub(TermRepository::class);
        $termRepository->method('findForOrganization')->willReturn($terms);
        $termRepository
            ->method('findForOffice')
            ->willReturnCallback(static fn(Office $office): array => array_values(array_filter(
                $terms,
                static fn(Term $term): bool => $term->getOffice() === $office,
            )));
        $officeRepository = $this->createStub(OfficeRepository::class);
        $officeRepository->method('findForOrganization')->willReturn($offices);
        $bylawsRepository = $this->createStub(BylawsRepository::class);
        $bylawsRepository->method('findForOrganization')->willReturn($versions);
        $calendar = new NoticeCalendar();
        $clock = new MockClock('2026-11-30 10:00');

        return new OfficeService(
            $officeRepository,
            $termRepository,
            $this->createStub(MemberRepository::class),
            new BylawsService(
                $bylawsRepository,
                new Registry(
                    [new Neutral($calendar, new VoteArithmetic()), new German($calendar, new VoteArithmetic())],
                    new Neutral($calendar, new VoteArithmetic()),
                ),
                $this->createStub(EntityManagerInterface::class),
                $clock,
            ),
            $this->createStub(ActivityService::class),
            $this->createStub(EntityManagerInterface::class),
            $clock,
        );
    }

    private function office(int $id, int $seats = 1): Office
    {
        $office = new Office($this->organization, new DateTimeImmutable('2020-01-01'));
        $office->setSeats($seats);
        new ReflectionProperty(Office::class, 'id')->setValue($office, $id);

        return $office;
    }

    private function term(Office $office, string $startsOn, ?string $plannedEnd): Term
    {
        $member = new Member($this->organization, $this->nextNumber++, new DateTimeImmutable('2020-01-01'));

        return $this->draft($office, $member, $startsOn, $plannedEnd);
    }

    private function draft(Office $office, Member $member, string $startsOn, ?string $plannedEnd = null): Term
    {
        $term = new Term($office, $member, new DateTimeImmutable($startsOn), new DateTimeImmutable('2020-01-01'));
        $term->setPlannedEndOn($plannedEnd === null ? null : new DateTimeImmutable($plannedEnd));

        return $term;
    }

    private function bylaws(string $inForceOn, bool $holdover, Representation $representation = Representation::Majority, int $signatories = 2): Bylaws
    {
        $version = new Bylaws($this->organization, new Parameters(0, false, 1, 1, $representation, $signatories, $holdover), new DateTimeImmutable($inForceOn));
        $version->setInForceOn(new DateTimeImmutable($inForceOn));

        return $version;
    }

    /**
     * @param list<TranslatableMessage> $messages
     * @return list<string>
     */
    private function keys(array $messages): array
    {
        return array_map(static fn(TranslatableMessage $message): string => $message->getMessage(), $messages);
    }
}
