<?php declare(strict_types=1);

namespace Plugin\Association\Tests\Unit\Service;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Plugin\Association\Entity\Bylaws;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Jurisdiction\NoticeCalendar;
use Plugin\Association\Jurisdiction\Parameters;
use Plugin\Association\Jurisdiction\Registry;
use Plugin\Association\Jurisdiction\Representation;
use Plugin\Association\Jurisdiction\Rulebook\German;
use Plugin\Association\Jurisdiction\Rulebook\Neutral;
use Plugin\Association\Jurisdiction\VoteArithmetic;
use Plugin\Association\Repository\BylawsRepository;
use Plugin\Association\Service\BylawsService;
use ReflectionProperty;
use Symfony\Component\Clock\MockClock;

class BylawsServiceTest extends TestCase
{
    private Organization $organization;

    protected function setUp(): void
    {
        $this->organization = new Organization('7', new DateTimeImmutable('2020-01-01'));
        $this->organization->setJurisdiction(German::JURISDICTION);
    }

    public function testTheLatestVersionInForceOnTheDateApplies(): void
    {
        // Arrange
        $first = $this->version(1, '2020-03-01', '2020-05-01');
        $second = $this->version(2, '2024-03-01', '2024-06-01');
        $pending = $this->version(3, '2026-03-01', null);
        $service = $this->service([$pending, $second, $first]);

        // Act
        $before = $service->inForceOn($this->organization, new DateTimeImmutable('2020-04-30'));
        $between = $service->inForceOn($this->organization, new DateTimeImmutable('2024-05-31'));
        $onTheDay = $service->inForceOn($this->organization, new DateTimeImmutable('2024-06-01 08:00'));
        $later = $service->inForceOn($this->organization, new DateTimeImmutable('2027-01-01'));

        // Assert
        static::assertNull($before);
        static::assertSame($first, $between);
        static::assertSame($second, $onTheDay);
        static::assertSame($second, $later, 'a version adopted but not yet in force never applies');
    }

    public function testOfTwoVersionsInForceOnTheSameDayTheLaterAdoptionWins(): void
    {
        // Arrange
        $earlier = $this->version(1, '2024-03-01', '2024-06-01');
        $later = $this->version(2, '2024-04-15', '2024-06-01');
        $service = $this->service([$earlier, $later]);

        // Act
        $inForce = $service->inForceOn($this->organization, new DateTimeImmutable('2024-07-01'));

        // Assert
        static::assertSame($later, $inForce);
    }

    public function testTheExitDateReadsTheVersionInForceOnTheDayNoticeIsReceived(): void
    {
        // Arrange
        $old = $this->version(1, '2020-03-01', '2020-05-01', new Parameters(0, false, 1, 1, Representation::Majority, 2, false));
        $new = $this->version(2, '2026-03-01', '2026-06-01', new Parameters(3, true, 1, 1, Representation::Majority, 2, false));
        $service = $this->service([$old, $new]);

        // Act
        $underOld = $service->exitDate($this->organization, new DateTimeImmutable('2026-05-20'));
        $underNew = $service->exitDate($this->organization, new DateTimeImmutable('2026-06-01'));

        // Assert
        static::assertSame('2026-05-20', $underOld->format('Y-m-d'));
        static::assertSame('2026-12-31', $underNew->format('Y-m-d'));
    }

    public function testWithoutBylawsTheRulebookDefaultsApply(): void
    {
        // Arrange
        $service = $this->service([]);

        // Act
        $draft = $service->draft($this->organization);

        // Assert
        static::assertSame(new German(new NoticeCalendar(), new VoteArithmetic())->defaults()->toArray(), $draft->getParameterData());
    }

    /**
     * @param list<Bylaws> $versions
     */
    private function service(array $versions): BylawsService
    {
        $repository = $this->createStub(BylawsRepository::class);
        $repository->method('findForOrganization')->willReturn($versions);
        $calendar = new NoticeCalendar();

        return new BylawsService(
            $repository,
            new Registry(
                [new Neutral($calendar, new VoteArithmetic()), new German($calendar, new VoteArithmetic())],
                new Neutral($calendar, new VoteArithmetic()),
            ),
            $this->createStub(EntityManagerInterface::class),
            new MockClock('2026-11-30 10:00'),
        );
    }

    private function version(int $id, string $adoptedOn, ?string $inForceOn, ?Parameters $parameters = null): Bylaws
    {
        $version = new Bylaws(
            $this->organization,
            $parameters ?? new Parameters(0, false, 1, 1, Representation::Majority, 2, false),
            new DateTimeImmutable($adoptedOn),
        );
        $version->setInForceOn($inForceOn === null ? null : new DateTimeImmutable($inForceOn));
        new ReflectionProperty(Bylaws::class, 'id')->setValue($version, $id);

        return $version;
    }
}
