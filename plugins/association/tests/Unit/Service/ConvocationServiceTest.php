<?php declare(strict_types=1);

namespace Plugin\Association\Tests\Unit\Service;

use App\Entity\Event;
use App\Entity\Location;
use App\Entity\User;
use App\Filter\Event\EventFilterService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Module\Email\Contract\BlocklistInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Plugin\Association\Emails\AssemblyCancellation;
use Plugin\Association\Emails\AssemblyInvitation;
use Plugin\Association\Emails\CircularRequest;
use Plugin\Association\Entity\AgendaItem;
use Plugin\Association\Entity\Assembly;
use Plugin\Association\Entity\AssemblyForm;
use Plugin\Association\Entity\AssemblyState;
use Plugin\Association\Entity\Convocation;
use Plugin\Association\Entity\Delivery;
use Plugin\Association\Entity\DeliveryChannel;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Jurisdiction\InvitationChannel;
use Plugin\Association\Jurisdiction\NoticeCalendar;
use Plugin\Association\Jurisdiction\Parameters;
use Plugin\Association\Jurisdiction\Representation;
use Plugin\Association\Jurisdiction\Rulebook\German;
use Plugin\Association\Jurisdiction\VoteArithmetic;
use Plugin\Association\Repository\DeliveryRepository;
use Plugin\Association\Service\AssemblyService;
use Plugin\Association\Service\BylawsService;
use Plugin\Association\Service\ConvocationService;
use Plugin\Association\Service\MeetingService;
use Plugin\Association\Service\OfficeService;
use Plugin\Association\Service\RegisterService;
use Plugin\Association\Service\ResolutionService;
use ReflectionProperty;
use Symfony\Component\Clock\MockClock;
use Tests\Unit\Stubs\BuildsAddresses;
use Twig\Environment;

class ConvocationServiceTest extends TestCase
{
    use BuildsAddresses;

    private const string TODAY = '2026-03-01 10:00';
    private const string MEETING = '2026-03-20 19:00';
    private const string BODY = '<h2>Einladung</h2>';

    private Organization $organization;

    protected function setUp(): void
    {
        $this->organization = new Organization('7', new DateTimeImmutable('2020-01-01'));
        $this->organization->setJurisdiction(German::JURISDICTION);
    }

    public function testADraftWithEverythingInPlaceMayBeSent(): void
    {
        // Arrange
        $service = $this->service([$this->member(1, email: 'a@example.org'), $this->member(2, street: 'Weg 1')]);

        // Act
        $readiness = $service->readiness($this->assembly(), null);

        // Assert
        static::assertSame([], $readiness->refusals);
        static::assertSame(
            ['email' => '2026-03-04', 'letter' => '2026-03-02'],
            array_map(static fn(DateTimeImmutable $day): string => $day->format('Y-m-d'), $readiness->lastDispatchDays),
        );
        static::assertSame(['email' => 1, 'letter' => 1, 'handover' => 0], $readiness->counts());
    }

    /** @return iterable<string, array{string, string}> */
    public static function refusalProvider(): iterable
    {
        yield 'without an event' => ['no_event', 'association_admin_assemblies.refusal_event_missing'];
        yield 'on an event that has started' => ['past_event', 'association_admin_assemblies.refusal_event_past'];
        yield 'with an empty agenda' => ['no_agenda', 'association_admin_assemblies.refusal_agenda_empty'];
        yield 'virtual without bylaws rule or member resolution' => ['virtual', 'association_admin_assemblies.refusal_virtual'];
        yield 'hybrid where the bylaws exclude it' => ['hybrid_excluded', 'association_admin_assemblies.refusal_hybrid'];
        yield 'hybrid without access instructions' => ['hybrid_no_access', 'association_admin_assemblies.refusal_access_missing'];
        yield 'a member with neither e-mail nor postal address' => ['uncovered', 'association_admin_assemblies.refusal_uncovered'];
        yield 'after the last day to post the letters' => ['too_late', 'association_admin_assemblies.refusal_too_late'];
    }

    #[DataProvider('refusalProvider')]
    public function testADispatchThatWouldVoidTheResolutionsIsRefused(string $case, string $expected): void
    {
        // Arrange
        $assembly = $this->assembly();
        if ($case === 'no_event') {
            $assembly->setEvent(null);
        }
        if ($case === 'no_agenda') {
            $assembly->removeAgendaItem($assembly->getAgenda()[0]);
        }
        if ($case === 'virtual') {
            $this->online($assembly, AssemblyForm::Virtual);
        }
        if ($case === 'hybrid_excluded') {
            $this->online($assembly, AssemblyForm::Hybrid);
        }
        if ($case === 'hybrid_no_access') {
            $assembly->setForm(AssemblyForm::Hybrid);
        }
        $members = $case === 'uncovered' ? [$this->member(1, street: 'Weg 1'), $this->member(2)] : [$this->member(1, street: 'Weg 1')];
        $clocks = ['past_event' => '2026-03-21 10:00', 'too_late' => '2026-03-03 10:00'];
        $service = $this->service($members, $this->parameters(hybridAllowed: $case !== 'hybrid_excluded'), $clocks[$case] ?? self::TODAY);

        // Act
        $readiness = $service->readiness($assembly, null);

        // Assert
        static::assertContains($expected, array_map(static fn($refusal): string => $refusal->getMessage(), $readiness->refusals));
    }

    public function testAMemberResolutionEnablesAVirtualAssembly(): void
    {
        // Arrange
        $assembly = $this->assembly();
        $this->online($assembly, AssemblyForm::Virtual);
        $this->organization->setVirtualEnabledOn(new DateTimeImmutable('2024-03-15'));
        $service = $this->service([$this->member(1, street: 'Weg 1')]);

        // Act
        $readiness = $service->readiness($assembly, null);

        // Assert
        static::assertSame([], $readiness->refusals);
    }

    public function testBylawsWithoutANoticePeriodWarnAndAskForConfirmation(): void
    {
        // Arrange
        $service = $this->service([$this->member(1, street: 'Weg 1')], $this->parameters(noticeDays: null));
        $actor = new User();

        // Act
        $refused = $service->dispatch($this->assembly(), $actor, [], false);
        $readiness = $service->readiness($this->assembly(), null);

        // Assert
        static::assertSame(['association_admin_assemblies.refusal_confirm'], array_map(static fn($refusal): string => $refusal->getMessage(), $refused));
        static::assertTrue($readiness->needsConfirmation);
        static::assertSame([], $readiness->lastDispatchDays);
    }

    public function testTheRecipientsAreTheActiveAndLeavingMembersOnTheDispatchDate(): void
    {
        // Arrange
        $leaving = $this->member(2, street: 'Weg 2');
        $leaving->recordNotice(new DateTimeImmutable('2026-01-10'), new DateTimeImmutable('2026-12-31'));
        $register = $this->createStub(RegisterService::class);
        $register->method('today')->willReturn(new DateTimeImmutable('2026-03-01'));
        $register->method('current')->willReturn([$this->member(1, email: 'a@example.org'), $leaving, $this->member(4, street: 'Weg 4')]);
        $service = $this->service([], register: $register);

        // Act
        $readiness = $service->readiness($this->assembly(), null, [4]);

        // Assert
        static::assertSame(
            [
                [1, DeliveryChannel::Email],
                [2, DeliveryChannel::Letter],
                [4, DeliveryChannel::Letter],
            ],
            array_map(static fn($recipient): array => [$recipient->member->getMemberNumber(), $recipient->channel], $readiness->recipients),
        );
    }

    public function testAHandOverCoversAMemberWithoutAnyAddress(): void
    {
        // Arrange
        $service = $this->service([$this->member(1, street: 'Weg 1'), $this->member(2)]);

        // Act
        $readiness = $service->readiness($this->assembly(), null, [2]);

        // Assert
        static::assertSame([], $readiness->refusals);
        static::assertSame(1, $readiness->counts()['handover']);
    }

    public function testUnderTheWrittenFormEveryMemberGetsALetter(): void
    {
        // Arrange
        $service = $this->service([$this->member(1, email: 'a@example.org', street: 'Weg 1')], $this->parameters(channel: InvitationChannel::Written));

        // Act
        $readiness = $service->readiness($this->assembly(), null);

        // Assert
        static::assertSame(DeliveryChannel::Letter, $readiness->recipients[0]->channel);
    }

    public function testDispatchFreezesTheDocumentAndRecordsOneDeliveryPerMember(): void
    {
        // Arrange
        $persisted = [];
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager
            ->method('persist')
            ->willReturnCallback(static function (object $entity) use (&$persisted): void {
                $persisted[] = $entity;
            });
        $invitation = $this->createMock(AssemblyInvitation::class);
        $invitation->expects($this->once())->method('send');
        $service = $this->service(
            [$this->member(1, email: 'a@example.org'), $this->member(2, street: 'Weg 2')],
            entityManager: $entityManager,
            invitation: $invitation,
        );
        $assembly = $this->assembly();

        // Act
        $refusals = $service->dispatch($assembly, new User(), [], false);

        // Assert
        static::assertSame([], $refusals);
        $convocation = $assembly->getConvocation();
        static::assertInstanceOf(Convocation::class, $convocation);
        static::assertSame([self::BODY, hash('sha256', self::BODY), true], [$convocation->getBody(), $convocation->getChecksum(), $convocation->isIntact()]);
        static::assertSame([14, German::JURISDICTION, German::VERSION], [
            $convocation->getNoticeDays(),
            $convocation->getJurisdiction(),
            $convocation->getRulebookVersion(),
        ]);
        static::assertSame(AssemblyState::Convened, $assembly->getStoredState());
        $deliveries = array_values(array_filter($persisted, static fn(object $entity): bool => $entity instanceof Delivery));
        static::assertSame(
            [
                [DeliveryChannel::Email,  '2026-03-01'],
                [DeliveryChannel::Letter, null],
            ],
            array_map(static fn(Delivery $delivery): array => [$delivery->getChannel(), $delivery->getDeliveredOn()?->format('Y-m-d')], $deliveries),
        );
    }

    #[TestWith(['de', 'München'])]
    #[TestWith(['en', 'Munich'])]
    public function testTheInvitationNamesTheCityInItsOwnLanguage(string $locale, string $city): void
    {
        // Arrange
        $venue = null;
        $twig = $this->createStub(Environment::class);
        $twig->method('render')->willReturnCallback(static function (string $template, array $context) use (&$venue): string {
            $venue = $context['venue'];

            return self::BODY;
        });
        $location = new Location()
            ->setName('Studio')
            ->setStreet('Marienplatz 1')
            ->setPostcode('80331')
            ->setCityId(self::MUNICH);
        $assembly = $this->assembly($locale);
        $assembly->getEvent()?->setLocation($location);
        $service = $this->service([$this->member(1, email: 'a@example.org')], twig: $twig);

        // Act
        $service->dispatch($assembly, new User(), [], false);

        // Assert
        static::assertSame(['Studio', 'Marienplatz 1', '80331 ' . $city], $venue);
    }

    public function testALetterPostedAfterTheLastDayIsMarkedLate(): void
    {
        // Arrange
        $assembly = $this->convened();
        $onTime = $this->delivery($assembly, 1, DeliveryChannel::Letter, '2026-03-02');
        $late = $this->delivery($assembly, 2, DeliveryChannel::Letter, '2026-03-03');
        $deliveries = $this->createStub(DeliveryRepository::class);
        $deliveries->method('findForAssembly')->willReturn([$onTime, $late]);
        $service = $this->service([], deliveries: $deliveries);

        // Act
        $lateIds = $service->lateDeliveryIds($assembly);

        // Assert
        static::assertSame([2 => true], $lateIds);
    }

    public function testAnEventMovedAfterDispatchIsFlagged(): void
    {
        // Arrange
        $assembly = $this->convened();
        $service = $this->service([]);
        $assembly->getEvent()?->setStart(new DateTimeImmutable('2026-03-27 19:00'));

        // Act
        $moved = $service->eventMoved($assembly);

        // Assert
        static::assertTrue($moved);
    }

    /**
     * @param list<Member> $members
     */
    private function service(
        array $members,
        ?Parameters $parameters = null,
        string $clock = self::TODAY,
        ?RegisterService $register = null,
        ?EntityManagerInterface $entityManager = null,
        ?AssemblyInvitation $invitation = null,
        ?DeliveryRepository $deliveries = null,
        ?Environment $twig = null,
    ): ConvocationService {
        $now = new DateTimeImmutable($clock);
        $bylaws = $this->createStub(BylawsService::class);
        $bylaws->method('parametersInForceOn')->willReturn($parameters ?? $this->parameters());
        $bylaws->method('rulebook')->willReturn(new German(new NoticeCalendar(), new VoteArithmetic()));
        if ($register === null) {
            $register = $this->createStub(RegisterService::class);
            $register->method('today')->willReturn($now->setTime(0, 0));
            $register->method('current')->willReturn($members);
        }
        $offices = $this->createStub(OfficeService::class);
        $offices->method('currentHolders')->willReturn([]);
        if ($twig === null) {
            $twig = $this->createStub(Environment::class);
            $twig->method('render')->willReturn(self::BODY);
        }

        return new ConvocationService(
            $this->createStub(AssemblyService::class),
            $bylaws,
            $offices,
            $register,
            $this->createStub(MeetingService::class),
            $this->createStub(ResolutionService::class),
            $deliveries ?? $this->createStub(DeliveryRepository::class),
            new EventFilterService([], []),
            $this->createStub(BlocklistInterface::class),
            $invitation ?? $this->createStub(AssemblyInvitation::class),
            $this->createStub(CircularRequest::class),
            $this->createStub(AssemblyCancellation::class),
            $twig,
            $entityManager ?? $this->createStub(EntityManagerInterface::class),
            new MockClock($now),
            $this->addresses(),
        );
    }

    private function parameters(?int $noticeDays = 14, InvitationChannel $channel = InvitationChannel::TextForm, bool $hybridAllowed = true): Parameters
    {
        return new Parameters(0, false, 1, 1, Representation::Majority, 2, false, $noticeDays, $channel, $hybridAllowed, false);
    }

    private function assembly(string $locale = 'de'): Assembly
    {
        $event = new Event();
        $event->setStart(new DateTimeImmutable(self::MEETING));
        $assembly = new Assembly($this->organization, $locale, new DateTimeImmutable('2026-02-01'));
        $assembly->setEvent($event);
        $assembly->setTitle('Jahreshauptversammlung 2026');
        $assembly->addAgendaItem(new AgendaItem($assembly, 1, 'Bericht des Vorstands', null));

        return $assembly;
    }

    private function convened(): Assembly
    {
        $assembly = $this->assembly();
        $assembly->convene(new Convocation(
            assembly: $assembly,
            body: self::BODY,
            locale: 'de',
            meetingStartsAt: new DateTimeImmutable(self::MEETING),
            noticeDays: 14,
            bylawsLabel: null,
            jurisdiction: German::JURISDICTION,
            rulebookVersion: German::VERSION,
            dispatchedBy: null,
            dispatcherName: 'Franklin Mays',
            dispatcherOffice: null,
            dispatchedAt: new DateTimeImmutable('2026-02-27 18:00'),
        ));

        return $assembly;
    }

    private function online(Assembly $assembly, AssemblyForm $form): void
    {
        $assembly->setForm($form);
        $assembly->setAccessInstructions('Zoom, Link folgt per E-Mail.');
    }

    private function delivery(Assembly $assembly, int $id, DeliveryChannel $channel, string $deliveredOn): Delivery
    {
        $delivery = new Delivery($assembly, $this->member($id, street: 'Weg ' . $id), $channel, null, new DateTimeImmutable('2026-02-27'));
        $delivery->record(new DateTimeImmutable($deliveredOn), null);
        new ReflectionProperty(Delivery::class, 'id')->setValue($delivery, $id);

        return $delivery;
    }

    private function member(int $number, ?string $email = null, ?string $street = null): Member
    {
        $member = new Member($this->organization, $number, new DateTimeImmutable('2020-01-01'));
        new ReflectionProperty(Member::class, 'id')->setValue($member, $number);
        $member->setFirstName('Member');
        $member->setLastName((string) $number);
        $member->setEmail($email);
        if ($street !== null) {
            $member->setStreet($street);
            $member->setPostalCode('22305');
            $member->setCity('Hamburg');
        }

        return $member;
    }
}
