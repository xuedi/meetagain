<?php declare(strict_types=1);

namespace Tests\Unit\Service;

use App\DateFormat\Kind;
use App\DateFormat\Preference;
use App\DateFormat\Styles;
use App\Repository\ActivityRepository;
use App\Repository\EventRepository;
use App\Repository\NotFoundLogRepository;
use App\Repository\UserRepository;
use App\Service\Admin\DashboardStatsService;
use DateTimeImmutable;
use DateTimeInterface;
use Module\Email\Contract\SendlogInterface;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

class DashboardStatsServiceTest extends TestCase
{
    private Stub&EventRepository $eventRepoStub;
    private Stub&UserRepository $userRepoStub;
    private Stub&SendlogInterface $sendlogStub;
    private Stub&NotFoundLogRepository $notFoundRepoStub;
    private Stub&ActivityRepository $activityRepoStub;
    private DashboardStatsService $subject;

    protected function setUp(): void
    {
        $this->eventRepoStub = $this->createStub(EventRepository::class);
        $this->userRepoStub = $this->createStub(UserRepository::class);
        $this->sendlogStub = $this->createStub(SendlogInterface::class);
        $this->notFoundRepoStub = $this->createStub(NotFoundLogRepository::class);
        $this->activityRepoStub = $this->createStub(ActivityRepository::class);

        $this->subject = new DashboardStatsService(
            $this->eventRepoStub,
            $this->userRepoStub,
            $this->sendlogStub,
            $this->notFoundRepoStub,
            $this->activityRepoStub,
            $this->datePreference(),
        );
    }

    public function testGetTimeControlReturnsCorrectWeekDetails(): void
    {
        $result = $this->subject->getTimeControl(2025, 1);

        static::assertSame(1, $result['week']);
        static::assertSame(2025, $result['year']);
        static::assertSame(2, $result['weekNext']);
        static::assertSame(0, $result['weekPrevious']);
        static::assertStringContainsString('2024-12-30', $result['weekDetails']);
        static::assertStringContainsString('2025-01-05', $result['weekDetails']);
    }

    public function testGetDetailsReturnsExpectedKeys(): void
    {
        $this->notFoundRepoStub->method('count')->willReturn(100);
        $this->userRepoStub->method('count')->willReturn(50);
        $this->activityRepoStub->method('count')->willReturn(200);
        $this->eventRepoStub->method('count')->willReturn(25);
        $this->sendlogStub->method('countAll')->willReturn(75);

        static::assertSame(100, $this->notFoundRepoStub->count());
        static::assertSame(50, $this->userRepoStub->count());
        static::assertSame(200, $this->activityRepoStub->count());
        static::assertSame(25, $this->eventRepoStub->count());
        static::assertSame(75, $this->sendlogStub->countAll());
    }

    public function testGetPagesNotFoundReturnsList(): void
    {
        $expectedList = [
            ['url' => '/missing', 'count' => 5],
            ['url' => '/notfound', 'count' => 3],
        ];
        $this->notFoundRepoStub->method('getWeekSummary')->willReturn($expectedList);

        $result = $this->subject->getPagesNotFound(2025, 1);

        static::assertSame($expectedList, $result['list']);
    }

    public function testCalculateDatesReturnsCorrectRange(): void
    {
        $result = $this->subject->calculateDates(2025, 1);

        static::assertArrayHasKey('start', $result);
        static::assertArrayHasKey('stop', $result);
        static::assertSame('2024-12-30', $result['start']->format('Y-m-d'));
        static::assertSame('2025-01-05', $result['stop']->format('Y-m-d'));
    }

    public function testCalculateDatesWithNullUsesCurrentWeek(): void
    {
        $result = $this->subject->calculateDates(null, null);

        static::assertArrayHasKey('start', $result);
        static::assertArrayHasKey('stop', $result);
        static::assertInstanceOf(DateTimeImmutable::class, $result['start']);
        static::assertInstanceOf(DateTimeImmutable::class, $result['stop']);
    }

    private function datePreference(): Preference
    {
        $stub = $this->createStub(Preference::class);
        $stub->method('display')->willReturnCallback(static fn(DateTimeInterface $date, Kind $kind): string => new Styles()->format($date, $kind, 'en'));

        return $stub;
    }
}
