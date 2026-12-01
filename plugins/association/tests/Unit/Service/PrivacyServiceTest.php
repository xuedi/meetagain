<?php declare(strict_types=1);

namespace Plugin\Association\Tests\Unit\Service;

use App\Service\Config\LanguageService;
use App\Service\Security\ContentSanitizer;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\PrivacyNotice;
use Plugin\Association\Repository\MemberRepository;
use Plugin\Association\Repository\PrivacyNoticeRepository;
use Plugin\Association\Service\PrivacyService;
use Plugin\Association\Service\RegisterService;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Twig\Environment;

class PrivacyServiceTest extends TestCase
{
    /** @return iterable<string, array{string, ?int}> */
    public static function dateProvider(): iterable
    {
        yield 'before the first version there is none' => ['2025-12-31', null];
        yield 'on the first publish day the first version applies' => ['2026-01-10', 1];
        yield 'between two versions the earlier applies' => ['2026-05-31', 1];
        yield 'on a day with two versions the higher number wins' => ['2026-06-01', 3];
        yield 'later days keep the latest version' => ['2027-01-01', 3];
    }

    #[DataProvider('dateProvider')]
    public function testTheNoticeGivenOnADateIsTheLatestPublishedOnOrBeforeIt(string $date, ?int $expected): void
    {
        // Arrange
        $organization = new Organization('7', new DateTimeImmutable('2020-01-01'));
        $notices = $this->createStub(PrivacyNoticeRepository::class);
        $notices
            ->method('findForOrganization')
            ->willReturn([
                $this->notice($organization, 3, '2026-06-01'),
                $this->notice($organization, 2, '2026-06-01'),
                $this->notice($organization, 1, '2026-01-10'),
            ]);
        $service = new PrivacyService(
            [],
            $notices,
            $this->createStub(MemberRepository::class),
            $this->createStub(RegisterService::class),
            $this->createStub(LanguageService::class),
            new ContentSanitizer(new HtmlSanitizer(new HtmlSanitizerConfig()), new HtmlSanitizer(new HtmlSanitizerConfig())),
            $this->createStub(Environment::class),
            $this->createStub(EntityManagerInterface::class),
            new MockClock('2026-11-30'),
        );

        // Act
        $notice = $service->noticeOn($organization, new DateTimeImmutable($date));

        // Assert
        static::assertSame($expected, $notice?->getVersion());
    }

    private function notice(Organization $organization, int $version, string $publishedOn): PrivacyNotice
    {
        return new PrivacyNotice(
            $organization,
            $version,
            'de',
            '<p>v' . $version . '</p>',
            new DateTimeImmutable($publishedOn),
            'Vorstand',
            new DateTimeImmutable($publishedOn),
        );
    }
}
