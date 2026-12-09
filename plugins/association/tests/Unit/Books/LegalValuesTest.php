<?php declare(strict_types=1);

namespace Plugin\Association\Tests\Unit\Books;

use App\Activity\ActivityService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Plugin\Association\Entity\LegalValueAddition;
use Plugin\Association\Jurisdiction\NoticeCalendar;
use Plugin\Association\Jurisdiction\Registry;
use Plugin\Association\Jurisdiction\Rulebook\German;
use Plugin\Association\Jurisdiction\Rulebook\Neutral;
use Plugin\Association\Jurisdiction\VoteArithmetic;
use Plugin\Association\Repository\LegalValueAdditionRepository;
use Plugin\Association\Service\LegalValues;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Translation\TranslatableMessage;

class LegalValuesTest extends TestCase
{
    /** @return iterable<string, array{string, string, int}> */
    public static function shippedProvider(): iterable
    {
        yield 'trainer allowance before the 2026 raise' => [German::TRAINER_ALLOWANCE, '2025-12-31', 300_000];
        yield 'trainer allowance from 2026' => [German::TRAINER_ALLOWANCE, '2026-01-01', 330_000];
        yield 'volunteer allowance 2025' => [German::VOLUNTEER_ALLOWANCE, '2025-06-30', 84_000];
        yield 'volunteer allowance 2026' => [German::VOLUNTEER_ALLOWANCE, '2026-06-30', 96_000];
        yield 'commercial revenue limit 2025' => [German::COMMERCIAL_REVENUE_LIMIT, '2025-12-31', 4_500_000];
        yield 'commercial revenue limit 2026' => [German::COMMERCIAL_REVENUE_LIMIT, '2026-01-01', 5_000_000];
        yield 'liability cap on its 2021 day' => [German::LIABILITY_CAP, '2021-04-07', 84_000];
        yield 'vouchers kept ten years before 2025' => [German::RETENTION_VOUCHERS, '2024-12-31', 10];
        yield 'vouchers kept eight years from 2025' => [German::RETENTION_VOUCHERS, '2025-01-01', 8];
    }

    #[DataProvider('shippedProvider')]
    public function testTheShippedValueInForceOnADay(string $key, string $day, int $expected): void
    {
        // Arrange
        $values = $this->values([]);

        // Act
        $value = $values->valueOn(German::JURISDICTION, $key, new DateTimeImmutable($day . ' 18:00'));

        // Assert
        static::assertSame($expected, $value?->value);
    }

    public function testAStoredValueWinsFromItsOwnDayOnly(): void
    {
        // Arrange
        $addition = new LegalValueAddition(
            German::JURISDICTION,
            German::TRAINER_ALLOWANCE,
            new DateTimeImmutable('2028-01-01'),
            360_000,
            'BGBl. 2027',
            'Admin',
            new DateTimeImmutable('2027-12-01'),
        );
        $values = $this->values([$addition]);

        // Act
        $before = $values->valueOn(German::JURISDICTION, German::TRAINER_ALLOWANCE, new DateTimeImmutable('2027-12-31'));
        $after = $values->valueOn(German::JURISDICTION, German::TRAINER_ALLOWANCE, new DateTimeImmutable('2028-01-01'));

        // Assert
        static::assertSame([330_000, false], [$before?->value, $before?->stored]);
        static::assertSame([360_000, true], [$after?->value, $after?->stored]);
    }

    public function testAnAdditionMustBeLaterThanTheNewestValueAndKnown(): void
    {
        // Arrange
        $values = $this->values([]);

        // Act
        $early = $values->additionViolations(German::JURISDICTION, German::TRAINER_ALLOWANCE, new DateTimeImmutable('2025-01-01'), 1);
        $unknown = $values->additionViolations(German::JURISDICTION, 'pocket_money', new DateTimeImmutable('2030-01-01'), 1);

        // Assert
        static::assertSame(['association_admin_legal_values.violation_not_later'], $this->keys($early));
        static::assertSame(['association_admin_legal_values.violation_unknown_key'], $this->keys($unknown));
    }

    public function testTheNeutralRulebookShipsNoValues(): void
    {
        // Act
        $value = $this->values([])->valueOn('', German::TRAINER_ALLOWANCE, new DateTimeImmutable('2026-01-01'));

        // Assert
        static::assertNull($value);
    }

    /**
     * @param list<LegalValueAddition> $additions
     */
    private function values(array $additions): LegalValues
    {
        $calendar = new NoticeCalendar();
        $arithmetic = new VoteArithmetic();
        $repository = $this->createStub(LegalValueAdditionRepository::class);
        $repository->method('findForJurisdiction')->willReturn($additions);

        return new LegalValues(
            new Registry([new German($calendar, $arithmetic)], new Neutral($calendar, $arithmetic)),
            $repository,
            $this->createStub(ActivityService::class),
            $this->createStub(EntityManagerInterface::class),
            new MockClock('2027-12-01'),
        );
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
