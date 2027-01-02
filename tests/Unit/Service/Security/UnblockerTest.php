<?php declare(strict_types=1);

namespace Tests\Unit\Service\Security;

use App\Enum\SecurityEventType;
use App\Enum\SecurityRecommendation;
use App\Repository\IncidentRepository;
use App\Repository\NotFoundLogRepository;
use App\Repository\SuspiciousUrlRepository;
use App\Service\Security\BlockedSessionStore;
use App\Service\Security\Provider\FuseSecurityProvider;
use App\Service\Security\Provider\NotFoundProvider;
use App\Service\Security\RequestIdentityResolver;
use App\Service\Security\SecurityProviderInterface;
use App\Service\Security\SuspiciousUrlMatcher;
use App\Service\Security\Unblocker;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Tests\Unit\Stubs\InMemoryAtomicStore;

class UnblockerTest extends TestCase
{
    private const string IP = '203.0.113.5';
    private const string OTHER_IP = '203.0.113.6';
    private const string ADDRESS_KEY = 'ip:203.0.113.5';

    private BlockedSessionStore $blockStore;

    protected function setUp(): void
    {
        $this->blockStore = new BlockedSessionStore(new ArrayAdapter(), new InMemoryAtomicStore(), new NullLogger());
    }

    public function testASingleMissingPageAfterTheUnblockDoesNotRecommendABlockAgain(): void
    {
        // Arrange
        $provider = $this->notFoundProvider();
        $report = null;
        for ($i = 0; $i < 60; ++$i) {
            $report = $provider->observe(SecurityEventType::NotFound, Request::create('/missing-' . $i), [], self::ADDRESS_KEY, self::IP);
        }
        static::assertSame(SecurityRecommendation::Block, $report?->recommendation);

        // Act
        $this->unblocker([$provider])->unblockAddress(self::IP);

        // Assert
        $next = $provider->observe(SecurityEventType::NotFound, Request::create('/missing'), [], self::ADDRESS_KEY, self::IP);
        static::assertSame(SecurityRecommendation::Handled, $next->recommendation);
    }

    public function testTheFuseStateOfTheAddressIsForgotten(): void
    {
        // Arrange
        $provider = new FuseSecurityProvider(new InMemoryAtomicStore(), new NullLogger());
        for ($i = 0; $i <= FuseSecurityProvider::EVENTS_PER_IP_FUSE; ++$i) {
            $provider->observe(SecurityEventType::NotFound, Request::create('/'), [], 's:any', self::IP);
        }

        // Act
        $this->unblocker([$provider])->unblockAddress(self::IP);

        // Assert
        $next = $provider->observe(SecurityEventType::NotFound, Request::create('/'), [], 's:any', self::IP);
        static::assertFalse($next->recommendation->isBlocking());
    }

    public function testAnAddressIsUnblockedWithTheSessionsBlockedFromIt(): void
    {
        // Arrange
        $this->blockStore->blockIp(self::IP, []);
        $this->blockStore->blockSession(self::ADDRESS_KEY, []);
        $this->blockStore->blockSession('s:browser', []);

        // Act
        $lifted = $this->unblocker([], [self::ADDRESS_KEY, 's:browser'])->unblockAddress(self::IP);

        // Assert
        static::assertSame(3, $lifted);
        static::assertSame([], $this->blockStore->listBlockedIps());
        static::assertSame([], $this->blockStore->listBlockedSessions());
    }

    public function testTheBlocksOfOtherAddressesStay(): void
    {
        // Arrange
        $this->blockStore->blockIp(self::IP, []);
        $this->blockStore->blockIp(self::OTHER_IP, []);
        $this->blockStore->blockSession('s:stranger', []);

        // Act
        $this->unblocker()->unblockAddress(self::IP);

        // Assert
        static::assertFalse($this->blockStore->isIpBlocked(self::IP));
        static::assertTrue($this->blockStore->isIpBlocked(self::OTHER_IP));
        static::assertTrue($this->blockStore->isSessionBlocked('s:stranger'));
    }

    public function testAnAddressWithoutABlockLiftsNothing(): void
    {
        // Act
        $lifted = $this->unblocker()->unblockAddress(self::IP);

        // Assert
        static::assertSame(0, $lifted);
    }

    /**
     * @param list<SecurityProviderInterface> $providers
     * @param list<string> $incidentSessionIds
     */
    private function unblocker(array $providers = [], array $incidentSessionIds = []): Unblocker
    {
        $incidents = $this->createStub(IncidentRepository::class);
        $incidents->method('findSessionIdsByIp')->willReturn($incidentSessionIds);

        return new Unblocker(
            $providers,
            $this->blockStore,
            new RequestIdentityResolver(new NullLogger()),
            $incidents,
            new MockClock(new DateTimeImmutable('2026-05-09 12:00:00')),
        );
    }

    private function notFoundProvider(): NotFoundProvider
    {
        $suspiciousUrls = $this->createStub(SuspiciousUrlRepository::class);
        $suspiciousUrls->method('findAllUrls')->willReturn([]);

        return new NotFoundProvider(
            new InMemoryAtomicStore(),
            new NullLogger(),
            $this->createStub(EntityManagerInterface::class),
            $this->createStub(NotFoundLogRepository::class),
            new SuspiciousUrlMatcher($suspiciousUrls),
        );
    }
}
