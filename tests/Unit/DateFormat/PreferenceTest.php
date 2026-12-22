<?php declare(strict_types=1);

namespace Tests\Unit\DateFormat;

use App\DateFormat\Config;
use App\DateFormat\DateStyle;
use App\DateFormat\Descriptor;
use App\DateFormat\Kind;
use App\DateFormat\Preference;
use App\DateFormat\TimeStyle;
use App\Entity\User;
use App\Publisher\PluginSettings\Resolver;
use App\Publisher\PluginSettings\ScopeProviderInterface;
use App\Publisher\PluginSettings\StoreInterface;
use App\Repository\UserRepository;
use App\Service\Admin\PluginSettingsService;
use App\Service\Config\LanguageTags;
use ArrayObject;
use DateTimeImmutable;
use Override;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Contracts\Translation\TranslatorInterface;

class PreferenceTest extends TestCase
{
    /** @var ArrayObject<string, object> */
    private ArrayObject $records;

    #[Override]
    protected function setUp(): void
    {
        $this->records = new ArrayObject();
    }

    public function testNothingStoredFallsBackToIsoAnd24Hours(): void
    {
        // Arrange
        $preference = $this->preference();

        // Act
        $styles = $preference->forMember(null, null);

        // Assert
        static::assertSame([DateStyle::Iso, TimeStyle::H24], [$styles->date, $styles->time]);
    }

    public function testTheGlobalRecordReplacesTheDefault(): void
    {
        // Arrange
        $preference = $this->preference();
        $preference->save(new Config(DateStyle::Dotted, TimeStyle::H12), null);

        // Act
        $styles = $preference->forMember(null, '7');

        // Assert
        static::assertSame([DateStyle::Dotted, TimeStyle::H12], [$styles->date, $styles->time]);
    }

    public function testAScopeRecordOverridesOnlyTheStylesItSets(): void
    {
        // Arrange
        $preference = $this->preference();
        $preference->save(new Config(DateStyle::Dotted, TimeStyle::H12), null);
        $preference->save(new Config(DateStyle::Long, null), '7');

        // Act
        $styles = $preference->forMember(null, '7');

        // Assert
        static::assertSame([DateStyle::Long, TimeStyle::H12], [$styles->date, $styles->time]);
    }

    public function testAMemberChoiceWinsOverTheScope(): void
    {
        // Arrange
        $preference = $this->preference();
        $preference->save(new Config(DateStyle::Long, TimeStyle::H24), '7');
        $member = new User()->setTimeStyle(TimeStyle::H12);

        // Act
        $styles = $preference->forMember($member, '7');

        // Assert
        static::assertSame([DateStyle::Long, TimeStyle::H12], [$styles->date, $styles->time]);
    }

    public function testTheCurrentRequestReadsTheSignedInMemberAndTheRequestScope(): void
    {
        // Arrange
        $member = new User()->setDateStyle(DateStyle::SlashDayFirst);
        $preference = $this->preference(member: $member, scopeId: '7');
        $preference->save(new Config(timeStyle: TimeStyle::H12), '7');

        // Act
        $formatted = $preference->display(new DateTimeImmutable('2025-12-30 14:30'), Kind::DateTime);

        // Assert
        static::assertSame('30/12/2025 02:30 PM', $formatted);
    }

    public function testARecipientIsLookedUpByAddress(): void
    {
        // Arrange
        $member = new User()->setDateStyle(DateStyle::Dotted);
        $preference = $this->preference(recipient: $member);

        // Act
        $styles = $preference->forRecipient('member@example.org', null);

        // Assert
        static::assertSame(DateStyle::Dotted, $styles->date);
    }

    private function preference(?User $member = null, ?string $scopeId = null, ?User $recipient = null): Preference
    {
        $descriptors = new PluginSettingsService([new Descriptor()]);
        $resolver = new Resolver($descriptors, [$this->store()], [$this->scopeProvider($scopeId)]);
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($member);
        $users = $this->createStub(UserRepository::class);
        $users->method('findOneBy')->willReturn($recipient);
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('getLocale')->willReturn('en');

        return new Preference($resolver, $security, $users, $translator, new LanguageTags());
    }

    private function store(): StoreInterface
    {
        $records = $this->records;

        return new class($records) implements StoreInterface {
            /** @param ArrayObject<string, object> $records */
            public function __construct(
                private readonly ArrayObject $records,
            ) {}

            public function supports(string $key, ?string $scopeId): bool
            {
                return true;
            }

            public function load(string $key, ?string $scopeId): ?object
            {
                return $this->records[$key . '|' . ($scopeId ?? '')] ?? null;
            }

            public function save(string $key, object $data, ?string $scopeId): void
            {
                $this->records[$key . '|' . ($scopeId ?? '')] = $data;
            }

            public function storedScopeIds(string $key): array
            {
                return [];
            }

            public function getPriority(): int
            {
                return 0;
            }
        };
    }

    private function scopeProvider(?string $scopeId): ScopeProviderInterface
    {
        return new class($scopeId) implements ScopeProviderInterface {
            public function __construct(
                private readonly ?string $scopeId,
            ) {}

            public function getScopeId(): ?string
            {
                return $this->scopeId;
            }

            public function runIn(string $scopeId, callable $work): mixed
            {
                return $work();
            }
        };
    }
}
