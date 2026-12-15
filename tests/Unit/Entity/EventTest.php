<?php declare(strict_types=1);

namespace Tests\Unit\Entity;

use App\Entity\Event;
use App\Entity\EventTranslation;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

class EventTest extends TestCase
{
    private const string NOW = '2026-11-05 18:00:00';

    public function testEventRunningUntilLaterIsNotOver(): void
    {
        // Arrange
        $event = new Event()
            ->setStart(new DateTimeImmutable('2026-11-05 17:00:00'))
            ->setStop(new DateTimeImmutable('2026-11-05 20:00:00'));

        // Act & Assert
        static::assertFalse($event->isOverAt(new DateTimeImmutable(self::NOW)));
    }

    public function testEventWhoseStopHasPassedIsOver(): void
    {
        // Arrange
        $event = new Event()
            ->setStart(new DateTimeImmutable('2026-11-05 15:00:00'))
            ->setStop(new DateTimeImmutable('2026-11-05 17:59:59'));

        // Act & Assert
        static::assertTrue($event->isOverAt(new DateTimeImmutable(self::NOW)));
    }

    public function testEventWithoutStopIsOverOnceItsStartHasPassed(): void
    {
        // Arrange
        $started = new Event()->setStart(new DateTimeImmutable('2026-11-05 17:30:00'));
        $upcoming = new Event()->setStart(new DateTimeImmutable('2026-11-05 18:30:00'));

        // Act & Assert
        static::assertTrue($started->isOverAt(new DateTimeImmutable(self::NOW)));
        static::assertFalse($upcoming->isOverAt(new DateTimeImmutable(self::NOW)));
    }

    #[DataProvider('metaDescriptionProvider')]
    public function testTheMetaDescriptionIsItsOwnFieldElseTheTitle(?string $metaDescription, string $expected): void
    {
        // Arrange
        $event = new Event()->addTranslation(
            new EventTranslation()
                ->setLanguage('en')
                ->setTitle('Go night')
                ->setDescription('<p>We play Go.</p>')
                ->setTeaser('Bring a board')
                ->setMetaDescription($metaDescription),
        );

        // Act
        $result = $event->getMetaDescription('en');

        // Assert
        static::assertSame($expected, $result);
    }

    /**
     * @return iterable<string, array{?string, string}>
     */
    public static function metaDescriptionProvider(): iterable
    {
        yield 'the meta description wins' => ['Weekly Go games for all levels', 'Weekly Go games for all levels'];
        yield 'the title stands in without one' => [null, 'Go night'];
        yield 'a blank meta description counts as none' => ['   ', 'Go night'];
    }

    public function testTheMetaDescriptionFallsBackToTheTitleForALocaleWithoutOne(): void
    {
        // Arrange
        $event = new Event()
            ->addTranslation(
                new EventTranslation()
                    ->setLanguage('en')
                    ->setTitle('Go night')
                    ->setDescription('')
                    ->setMetaDescription('Weekly Go games'),
            )
            ->addTranslation(
                new EventTranslation()
                    ->setLanguage('de')
                    ->setTitle('Go-Abend')
                    ->setDescription(''),
            );

        // Act
        $result = $event->getMetaDescription('de');

        // Assert
        static::assertSame('Go-Abend', $result);
    }

    public static function onlineUrlProvider(): iterable
    {
        yield 'no link is accepted' => [null, []];
        yield 'an https meeting link is accepted' => ['https://meet.jit.si/reading-circle', []];
        yield 'a plain http link is refused' => ['http://meet.jit.si/reading-circle', ['admin_event.validator_online_url_https']];
        yield 'a javascript link is refused' => ['javascript:alert(1)', ['admin_event.validator_online_url_https']];
        yield 'a host without a top-level domain is refused' => ['https://intranet/room', ['admin_event.validator_online_url_https']];
        yield 'a link longer than the column is refused' => [
            'https://meet.example.org/' . str_repeat('a', Event::ONLINE_URL_MAX_LENGTH),
            ['admin_event.validator_online_url_too_long'],
        ];
    }

    #[DataProvider('onlineUrlProvider')]
    public function testTheOnlineLinkMustBeAnHttpsAddressWithinTheColumnLength(?string $onlineUrl, array $expectedMessages): void
    {
        // Arrange
        $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
        $event = new Event()->setOnlineUrl($onlineUrl);

        // Act
        $violations = $validator->validateProperty($event, 'onlineUrl');

        // Assert
        $messages = [];
        foreach ($violations as $violation) {
            $messages[] = $violation->getMessageTemplate();
        }
        static::assertSame($expectedMessages, $messages);
    }

    public function testAnEventIsOnlineOnlyWhenItCarriesALink(): void
    {
        // Arrange
        $event = new Event();

        // Act & Assert
        static::assertFalse($event->isOnline());
        static::assertFalse($event->setOnlineUrl('')->isOnline());
        static::assertTrue($event->setOnlineUrl('https://meet.example.org/room')->isOnline());
    }
}
