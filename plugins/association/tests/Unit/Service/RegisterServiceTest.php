<?php declare(strict_types=1);

namespace Plugin\Association\Tests\Unit\Service;

use App\Activity\ActivityService;
use App\Entity\User;
use App\Filter\Member\MemberFilterService;
use Closure;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Plugin\Association\Entity\Claim;
use Plugin\Association\Entity\ExitReason;
use Plugin\Association\Entity\Invitation;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Jurisdiction\NoticeCalendar;
use Plugin\Association\Jurisdiction\Rulebook\German;
use Plugin\Association\Jurisdiction\Rulebook\Neutral;
use Plugin\Association\Jurisdiction\RulebookInterface;
use Plugin\Association\Jurisdiction\VoteArithmetic;
use Plugin\Association\Repository\CandidateRepository;
use Plugin\Association\Repository\ClaimRepository;
use Plugin\Association\Repository\DeliveryRepository;
use Plugin\Association\Repository\DemandRepository;
use Plugin\Association\Repository\ElectorRepository;
use Plugin\Association\Repository\InvitationRepository;
use Plugin\Association\Repository\MemberRepository;
use Plugin\Association\Repository\OrganizationRepository;
use Plugin\Association\Repository\PrivacyNoticeRepository;
use Plugin\Association\Service\BylawsService;
use Plugin\Association\Service\ChargeService;
use Plugin\Association\Service\MandateService;
use Plugin\Association\Service\RegisterService;
use ReflectionProperty;
use Symfony\Component\Clock\MockClock;

class RegisterServiceTest extends TestCase
{
    /** @return iterable<string, array{Closure(Member, Member): list<Member>, string}> */
    public static function payerProvider(): iterable
    {
        yield 'a member paying for themselves' => [
            static function (Member $member): array {
                $member->setPayer($member);

                return [];
            },
            'association_admin_register.violation_payer_self',
        ];
        yield 'a payer from another association' => [
            static function (Member $member): array {
                $member->setPayer(new Member(new Organization('8', new DateTimeImmutable('2020-01-01')), 3, new DateTimeImmutable('2024-01-01')));

                return [];
            },
            'association_admin_register.violation_payer_elsewhere',
        ];
        yield 'a payer who is paid for' => [
            static function (Member $member, Member $payer): array {
                $member->setPayer($payer);
                $payer->setPayer(new Member($member->getOrganization(), 4, new DateTimeImmutable('2024-01-01')));

                return [];
            },
            'association_admin_register.violation_payer_chain',
        ];
        yield 'a member who pays for others' => [
            static function (Member $member, Member $payer): array {
                $member->setPayer($payer);

                return [new Member($member->getOrganization(), 5, new DateTimeImmutable('2024-01-01'))];
            },
            'association_admin_register.violation_payer_chain',
        ];
    }

    /**
     * @param Closure(Member, Member): list<Member> $arrange
     */
    #[DataProvider('payerProvider')]
    public function testAPayerMustBeAnotherMemberOfTheSameAssociationWithoutAPayerOfTheirOwn(Closure $arrange, string $expected): void
    {
        // Arrange
        $organization = new Organization('7', new DateTimeImmutable('2020-01-01'));
        $member = $this->member($organization, 1, 1);
        $service = $this->service($arrange($member, $this->member($organization, 2, 2)));

        // Act
        $violations = $service->violations($member);

        // Assert
        static::assertSame([$expected], array_map(static fn($violation): string => $violation->getMessage(), $violations));
    }

    public function testAMemberNumberHeldByAnotherMemberIsRefused(): void
    {
        // Arrange
        $organization = new Organization('7', new DateTimeImmutable('2020-01-01'));
        $member = $this->member($organization, 1, 12);
        $members = $this->createStub(MemberRepository::class);
        $members->method('findOneByNumber')->willReturn($this->member($organization, 2, 12));
        $members->method('findPayees')->willReturn([]);
        $service = $this->service([], $members);

        // Act
        $violations = $service->violations($member);

        // Assert
        static::assertSame(
            ['association_admin_register.violation_number_taken'],
            array_map(static fn($violation): string => $violation->getMessage(), $violations),
        );
    }

    public function testLeavingAndFormerAreReadFromTheExitDateAgainstToday(): void
    {
        // Arrange
        $member = $this->member(new Organization('7', new DateTimeImmutable('2020-01-01')), 1, 1);
        $member->recordNotice(new DateTimeImmutable('2026-09-30'), new DateTimeImmutable('2026-12-31'));

        // Act
        $onTheLastDay = [$member->isLeaving(new DateTimeImmutable('2026-12-31 23:00')), $member->isFormer(new DateTimeImmutable('2026-12-31 23:00'))];
        $theDayAfter = [$member->isLeaving(new DateTimeImmutable('2027-01-01')), $member->isFormer(new DateTimeImmutable('2027-01-01'))];

        // Assert
        static::assertSame([true, false], $onTheLastDay);
        static::assertSame([false, true], $theDayAfter);
    }

    public function testAccountSuggestionsAreRankedByWhatMatchesAndANonMatchIsLeftOut(): void
    {
        // Arrange
        $member = $this->member(new Organization('7', new DateTimeImmutable('2020-01-01')), 1, 4);
        $member->setFirstName('Erika');
        $member->setLastName('Müster');
        $member->setEmail('Erika@Example.org');
        $members = $this->createStub(MemberRepository::class);
        $members->method('findLinkedUserIds')->willReturn([]);
        $members
            ->method('findSuggestedAccounts')
            ->willReturn([
                $this->account('Nobody Else', 'x@example.org'),
                $this->account('Erika Schmidt', 'y@example.org'),
                $this->account('Hans Muster', 'z@example.org'),
                $this->account('erika muster', 'erika@example.org'),
            ]);

        // Act
        $suggestions = $this->service([], $members)->accountSuggestions($member);

        // Assert
        static::assertSame(
            [
                ['erika muster', [RegisterService::REASON_NAME, RegisterService::REASON_EMAIL]],
                ['Hans Muster', [RegisterService::REASON_LAST_NAME]],
                ['Erika Schmidt', [RegisterService::REASON_FIRST_NAME]],
            ],
            array_map(static fn(array $suggestion): array => [$suggestion['user']->getName(), $suggestion['reasons']], $suggestions),
        );
    }

    public function testALinkedOrNewMemberGetsNoSuggestions(): void
    {
        // Arrange
        $organization = new Organization('7', new DateTimeImmutable('2020-01-01'));
        $linked = $this->member($organization, 1, 4);
        $linked->setLastName('Muster');
        $linked->setUser(new User());
        $new = new Member($organization, 5, new DateTimeImmutable('2024-01-01'));
        $new->setLastName('Muster');
        $members = $this->createMock(MemberRepository::class);
        $members->expects($this->never())->method('findSuggestedAccounts');

        // Act
        $suggestions = [$this->service([], $members)->accountSuggestions($linked), $this->service([], $members)->accountSuggestions($new)];

        // Assert
        static::assertSame([[], []], $suggestions);
    }

    /** @return iterable<string, array{RulebookInterface, ?int, string, ?string}> */
    public static function retentionProvider(): iterable
    {
        $german = new German(new NoticeCalendar(), new VoteArithmetic());
        $neutral = new Neutral(new NoticeCalendar(), new VoteArithmetic());

        yield 'the German default counts three calendar years after the year of leaving' => [$german, null, '2022-05-31', '2025-12-31'];
        yield 'an exit on 31 December counts from that year' => [$german, null, '2022-12-31', '2025-12-31'];
        yield 'the association\'s own number wins over the rulebook' => [$german, 1, '2022-05-31', '2023-12-31'];
        yield 'zero years ends with the year of leaving' => [$neutral, 0, '2022-05-31', '2022-12-31'];
        yield 'the neutral rulebook without an own number sets no clock' => [$neutral, null, '2022-05-31', null];
    }

    #[DataProvider('retentionProvider')]
    public function testTheRetentionEndIsTheEndOfACalendarYearAfterTheExit(RulebookInterface $rulebook, ?int $ownYears, string $exitOn, ?string $expected): void
    {
        // Arrange
        $organization = new Organization('7', new DateTimeImmutable('2020-01-01'));
        $organization->setFormerRetentionYears($ownYears);
        $member = $this->member($organization, 1, 4);
        $member->recordExit(new DateTimeImmutable($exitOn), ExitReason::Other);
        $bylaws = $this->createStub(BylawsService::class);
        $bylaws->method('rulebook')->willReturn($rulebook);

        // Act
        $end = $this->service([], bylaws: $bylaws)->retentionEndFor($member);

        // Assert
        static::assertSame($expected, $end?->format('Y-m-d'));
    }

    public function testPseudonymisingClearsThePersonAndKeepsTheMembership(): void
    {
        // Arrange
        $organization = new Organization('7', new DateTimeImmutable('2020-01-01'));
        $payer = $this->member($organization, 2, 9);
        $member = $this->formerMember($organization);
        $member->setPayer($payer);
        $account = $this->account('Erika Muster', 'erika@example.org');
        $member->setUser($account);
        $invitation = new Invitation($member, str_repeat('a', 64), null, new DateTimeImmutable('2026-11-01'));
        $claim = new Claim($organization, $account, 'Erika', 'Muster', 4, null, new DateTimeImmutable('2026-11-01'));
        $invitations = $this->createStub(InvitationRepository::class);
        $invitations->method('findOneForMember')->willReturn($invitation);
        $claims = $this->createStub(ClaimRepository::class);
        $claims->method('findOneForUser')->willReturn($claim);
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $removed = [];
        $entityManager
            ->method('remove')
            ->willReturnCallback(static function (object $entity) use (&$removed): void {
                $removed[] = $entity;
            });

        // Act
        $done = $this->service([], invitations: $invitations, claims: $claims, entityManager: $entityManager)->pseudonymise($member, null);

        // Assert
        static::assertTrue($done);
        static::assertSame(['', '', null, null, null, null, null, null, null, null, null], [
            $member->getFirstName(),
            $member->getLastName(),
            $member->getEmail(),
            $member->getPhone(),
            $member->getStreet(),
            $member->getPostalCode(),
            $member->getCity(),
            $member->getListingConsentOn(),
            $member->getPhotoConsentOn(),
            $member->getPublicationConsentOn(),
            $member->getUser(),
        ]);
        static::assertSame([4, '1990-03-01', '2019-09-01', '2019-12-31', ExitReason::Notice, $payer, '2015-01-01', '2026-11-30'], [
            $member->getMemberNumber(),
            $member->getJoinedOn()->format('Y-m-d'),
            $member->getNoticeReceivedOn()?->format('Y-m-d'),
            $member->getExitOn()?->format('Y-m-d'),
            $member->getExitReason(),
            $member->getPayer(),
            $member->getPrivacyNoticeGivenOn()?->format('Y-m-d'),
            $member->getPseudonymisedOn()?->format('Y-m-d'),
        ]);
        static::assertSame([$invitation, $claim], $removed);
    }

    public function testPseudonymisingTwiceOrACurrentMemberChangesNothing(): void
    {
        // Arrange
        $organization = new Organization('7', new DateTimeImmutable('2020-01-01'));
        $former = $this->formerMember($organization);
        $current = $this->member($organization, 2, 5);
        $current->setLastName('Aktiv');
        $service = $this->service([]);
        $service->pseudonymise($former, null);

        // Act
        $again = $service->pseudonymise($former, null);
        $refused = $service->pseudonymise($current, null);

        // Assert
        static::assertSame([false, false], [$again, $refused]);
        static::assertSame('2026-11-30', $former->getPseudonymisedOn()?->format('Y-m-d'));
        static::assertSame(['Aktiv', null], [$current->getLastName(), $current->getPseudonymisedOn()]);
    }

    public function testMoneyStillOwedOrARecentlyUsedMandateHoldsTheEntryBack(): void
    {
        // Arrange
        $organization = new Organization('7', new DateTimeImmutable('2020-01-01'));
        $owing = $this->formerMember($organization);
        $debited = $this->formerMember($organization);
        $ledger = $this->createStub(ChargeService::class);
        $ledger->method('outstandingOf')->willReturnCallback(static fn(Member $member): array => $member === $owing ? [['open' => 1]] : []);
        $mandates = $this->createStub(MandateService::class);
        $mandates->method('retainedUntil')->willReturnCallback(static fn(Member $member): ?DateTimeImmutable => $member === $debited
            ? new DateTimeImmutable('2027-05-02')
            : null);
        $service = $this->service([], ledger: $ledger, mandates: $mandates);

        // Act
        $owingHold = $service->financeHold($owing);
        $debitedHold = $service->financeHold($debited);
        $pseudonymised = $service->pseudonymise($debited, null);

        // Assert
        static::assertSame('association_admin_register.hold_open_charges', $owingHold['reason'] ?? null);
        static::assertSame(['association_admin_register.hold_mandate', '2027-05-02'], [
            $debitedHold['reason'] ?? null,
            $debitedHold['until']?->format('Y-m-d'),
        ]);
        static::assertFalse($pseudonymised);
        static::assertSame('Muster', $debited->getLastName());
    }

    private function formerMember(Organization $organization): Member
    {
        $member = $this->member($organization, 1, 4);
        $member->setFirstName('Erika');
        $member->setLastName('Muster');
        $member->setEmail('erika@example.org');
        $member->setPhone('040 123');
        $member->setStreet('Musterweg 1');
        $member->setPostalCode('22083');
        $member->setCity('Hamburg');
        $member->setJoinedOn(new DateTimeImmutable('1990-03-01'));
        $member->setListingConsentOn(new DateTimeImmutable('2016-01-01'));
        $member->setPhotoConsentOn(new DateTimeImmutable('2016-01-01'));
        $member->setPublicationConsentOn(new DateTimeImmutable('2016-01-01'));
        $member->setPrivacyNoticeGivenOn(new DateTimeImmutable('2015-01-01'));
        $member->recordNotice(new DateTimeImmutable('2019-09-01'), new DateTimeImmutable('2019-12-31'));

        return $member;
    }

    private function account(string $name, string $email): User
    {
        $user = new User();
        $user->setName($name);
        $user->setEmail($email);

        return $user;
    }

    /**
     * @param list<Member> $payees
     */
    private function service(
        array $payees,
        ?MemberRepository $members = null,
        ?BylawsService $bylaws = null,
        ?InvitationRepository $invitations = null,
        ?ClaimRepository $claims = null,
        ?EntityManagerInterface $entityManager = null,
        ?ChargeService $ledger = null,
        ?MandateService $mandates = null,
    ): RegisterService {
        if ($members === null) {
            $members = $this->createStub(MemberRepository::class);
            $members->method('findOneByNumber')->willReturn(null);
            $members->method('findPayees')->willReturn($payees);
        }

        return new RegisterService(
            $members,
            $this->createStub(OrganizationRepository::class),
            $invitations ?? $this->createStub(InvitationRepository::class),
            $claims ?? $this->createStub(ClaimRepository::class),
            $this->createStub(PrivacyNoticeRepository::class),
            $this->createStub(DeliveryRepository::class),
            $this->createStub(ElectorRepository::class),
            $this->createStub(CandidateRepository::class),
            $this->createStub(DemandRepository::class),
            $bylaws ?? $this->createStub(BylawsService::class),
            $this->createStub(MemberFilterService::class),
            $this->createStub(ActivityService::class),
            $entityManager ?? $this->createStub(EntityManagerInterface::class),
            new MockClock('2026-11-30'),
            $ledger ?? $this->createStub(ChargeService::class),
            $mandates ?? $this->createStub(MandateService::class),
        );
    }

    private function member(Organization $organization, int $id, int $number): Member
    {
        $member = new Member($organization, $number, new DateTimeImmutable('2024-01-01'));
        new ReflectionProperty(Member::class, 'id')->setValue($member, $id);

        return $member;
    }
}
