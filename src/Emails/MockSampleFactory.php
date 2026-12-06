<?php declare(strict_types=1);

namespace App\Emails;

use App\Enum\ImageReportReason;
use App\Service\Http\RequestHostResolver;
use App\Service\Member\Erasure;
use DateInterval;
use DateTimeImmutable;
use Module\Email\Contract\DateText;
use Module\Email\Contract\DateValue;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

readonly class MockSampleFactory
{
    private const int EVENT_ID = 12;
    private const string FALLBACK_LOCALE = 'en';
    private const string EVENT_TIME = '19:00';
    private const string PREVIOUS_EVENT_TIME = '17:30';
    private const string BEFORE = '<ma-date-before>';
    private const string AFTER = '<ma-date-after>';

    /** @var array<string, array<string, string>> */
    private const array WORLDS = [
        'en' => [
            'recipientName' => 'Florence Shaw',
            'senderName' => 'Phoenix Baker',
            'attendeeNames' => 'Phoenix Baker, Olivia Rhye',
            'adminName' => 'Aysha Becker',
            'originName' => 'Wednesday Spanish Table',
            'eventTitle' => 'Wednesday Spanish Conversation Table',
            'previousLocation' => 'Bar La Esquina',
            'eventLocation' => 'Instituto Hispano Berlin',
            'announcementTitle' => 'New venue for our Wednesday table',
            'announcementBody' => '<p>From September the Wednesday conversation table moves to Instituto Hispano Berlin.</p><p>Same time, two streets further along - see you there.</p>',
            'messageText' => 'Could you put me on the list for Wednesday? I am bringing a friend along.',
            'responseText' => 'You are both on the list for Wednesday - no need to bring anything.',
        ],
        'de' => [
            'recipientName' => 'Eduard Franz',
            'senderName' => 'Marco Gross',
            'attendeeNames' => 'Marco Gross, Lana Steiner',
            'adminName' => 'Aysha Becker',
            'originName' => 'Filmabend Kreuzberg',
            'eventTitle' => 'Zweiwöchentlicher Filmabend - Kommend',
            'previousLocation' => 'Kreuzberg Screening Room',
            'eventLocation' => 'Kino Central',
            'announcementTitle' => 'Neuer Ort für unseren Filmabend',
            'announcementBody' => '<p>Ab September läuft der zweiwöchentliche Filmabend im Kino Central.</p><p>Gleiche Uhrzeit, zwei Straßen weiter - bis dann.</p>',
            'messageText' => 'Kannst du mich für Mittwoch auf die Liste setzen? Ich bringe eine Freundin mit.',
            'responseText' => 'Ihr steht beide für Mittwoch auf der Liste - mitbringen musst du nichts.',
        ],
        'zh' => [
            'recipientName' => 'Crystal Liu',
            'senderName' => 'Nicolas Wang',
            'attendeeNames' => 'Nicolas Wang, Maxwell Tan',
            'adminName' => 'Aysha Becker',
            'originName' => '中文短语交流会',
            'eventTitle' => '中文短语交流会',
            'previousLocation' => 'Kino Central',
            'eventLocation' => 'Long Jing Teahouse',
            'announcementTitle' => '交流会换了新场地',
            'announcementBody' => '<p>从九月起，中文短语交流会将在 Long Jing Teahouse 举行。</p><p>时间不变，欢迎大家继续参加。</p>',
            'messageText' => '可以帮我把周三的名额加上吗？我会带一位朋友一起来。',
            'responseText' => '已经帮你们两位加上周三的名额了，什么都不用带。',
        ],
        'fr' => [
            'recipientName' => 'Noah Pierre',
            'senderName' => 'Mathilde Lewis',
            'attendeeNames' => 'Mathilde Lewis, Noel Baldwin',
            'adminName' => 'Aysha Becker',
            'originName' => 'Supper Club au jardin',
            'eventTitle' => 'Supper Club au jardin - thali sud-indien',
            'previousLocation' => 'Neukölln Loft Kitchen',
            'eventLocation' => 'Schöneberg Garden House',
            'announcementTitle' => 'Nouveau lieu pour notre dîner',
            'announcementBody' => '<p>À partir de septembre, le supper club se tiendra à la Schöneberg Garden House.</p><p>Même heure, deux rues plus loin - à bientôt.</p>',
            'messageText' => 'Peux-tu m\'ajouter à la liste pour mercredi ? Je viens avec une amie.',
            'responseText' => 'Vous êtes toutes les deux sur la liste pour mercredi - inutile d\'apporter quoi que ce soit.',
        ],
        'es' => [
            'recipientName' => 'Sophia Perez',
            'senderName' => 'Owen Garcia',
            'attendeeNames' => 'Owen Garcia, Isla Allison',
            'adminName' => 'Aysha Becker',
            'originName' => 'Mesa de conversación de los miércoles',
            'eventTitle' => 'Mesa de conversación en español los miércoles',
            'previousLocation' => 'Instituto Hispano Berlin',
            'eventLocation' => 'Bar La Esquina',
            'announcementTitle' => 'Nuevo lugar para la mesa de los miércoles',
            'announcementBody' => '<p>Desde septiembre la mesa de conversación se traslada al Bar La Esquina.</p><p>Misma hora, dos calles más allá. ¡Nos vemos!</p>',
            'messageText' => '¿Puedes apuntarme a la lista del miércoles? Voy con una amiga.',
            'responseText' => 'Las dos estáis en la lista del miércoles; no hace falta que traigáis nada.',
        ],
    ];

    public function __construct(
        private RequestHostResolver $host,
        private TranslatorInterface $translator,
        private ClockInterface $clock,
    ) {}

    public function create(string $locale): MockSample
    {
        $world = self::WORLDS[$locale] ?? self::WORLDS[self::FALLBACK_LOCALE];
        $now = $this->clock->now();
        $eventStart = new DateTimeImmutable($now->format('Y-m-d') . ' ' . self::EVENT_TIME);
        $host = rtrim($this->host->getSchemeAndHost(), '/');
        $url = $this->host->getHost();
        $erasureWindow = new DateInterval(sprintf('P%dD', Erasure::ERASURE_WINDOW_DAYS));
        $dates = new MockSampleDates(
            createdAt: DateValue::dateTime($now->sub(new DateInterval('PT2H'))),
            expiresAt: DateValue::dateTime($now->add(new DateInterval('P1D'))),
            chargeDate: DateValue::date($now->add(new DateInterval('P7D'))),
            retryDate: DateValue::date($now->add(new DateInterval('P3D'))),
            suspendedSince: DateValue::date($now->sub(new DateInterval('P1M'))),
            erasureDate: DateValue::date($now->add($erasureWindow)),
        );

        return new MockSample(
            locale: $locale,
            host: $host,
            url: $url,
            recipientName: $world['recipientName'],
            senderName: $world['senderName'],
            attendeeNames: $world['attendeeNames'],
            adminName: $world['adminName'],
            originName: $world['originName'],
            eventId: self::EVENT_ID,
            eventTitle: $world['eventTitle'],
            eventLocation: $world['eventLocation'],
            eventDate: DateValue::date($eventStart),
            eventTime: DateValue::time($eventStart),
            eventStart: DateValue::dateTime($eventStart),
            announcementTitle: $world['announcementTitle'],
            announcementBody: $world['announcementBody'],
            messageText: $world['messageText'],
            responseText: $world['responseText'],
            dates: $dates,
        );
    }

    public function changesHtml(MockSample $sample): DateText
    {
        $world = self::WORLDS[$sample->locale] ?? self::WORLDS[self::FALLBACK_LOCALE];

        $lines = [
            $this->translator->trans(
                'email_event_update.line_start',
                [
                    '%before%' => self::BEFORE,
                    '%after%' => self::AFTER,
                ],
                'messages',
                $sample->locale,
            ),
            $this->translator->trans(
                'email_event_update.line_location',
                ['%before%' => htmlspecialchars($world['previousLocation']), '%after%' => htmlspecialchars($sample->eventLocation)],
                'messages',
                $sample->locale,
            ),
        ];

        $previousStart = new DateTimeImmutable($sample->eventStart->value->format('Y-m-d') . ' ' . self::PREVIOUS_EVENT_TIME);
        $dates = [self::BEFORE => DateValue::dateTime($previousStart), self::AFTER => $sample->eventStart];

        return new DateText('<ul><li>' . implode('</li><li>', $lines) . '</li></ul>', $dates);
    }

    public function removedDatesHtml(MockSample $sample): DateText
    {
        $start = $sample->eventStart->value;
        $dates = [
            '<ma-date-0>' => DateValue::dateTime($start->add(new DateInterval('P7D'))),
            '<ma-date-1>' => DateValue::dateTime($start->add(new DateInterval('P14D'))),
        ];

        return new DateText('<ul><li>' . implode('</li><li>', array_keys($dates)) . '</li></ul>', $dates);
    }

    public function eventsHtml(MockSample $sample): DateText
    {
        $url = sprintf('%s/%s/event/%d', $sample->host, $sample->locale, $sample->eventId);

        $html = sprintf(
            '<div class="card"><p><strong>%s</strong></p><p>%s - %s</p><p><a href="%s">%s</a> &nbsp; <a href="%s#rsvp">%s</a></p></div>',
            htmlspecialchars($sample->eventTitle),
            '<ma-date-0>',
            htmlspecialchars($sample->eventLocation),
            $url,
            htmlspecialchars($this->translator->trans('email_upcoming_events.button_more_info', [], null, $sample->locale)),
            $url,
            htmlspecialchars($this->translator->trans('email_upcoming_events.button_rsvp', [], null, $sample->locale)),
        );

        return new DateText($html, ['<ma-date-0>' => $sample->eventStart]);
    }

    public function sectionsHtml(string $locale): string
    {
        $reportedImage = $this->translator->trans(
            'notifications.item_reported_image',
            [
                '%image%' => '318',
                '%reason%' => $this->translator->trans(ImageReportReason::Copyright->label(), [], null, $locale),
            ],
            null,
            $locale,
        );

        return sprintf(
            '<h3>%s</h3><ul><li>Zuzanna Burke (zuzanna.burke@example.org)</li></ul><h3>%s</h3><ul><li>%s</li></ul>',
            htmlspecialchars($this->translator->trans('notifications.section_pending_approval', [], null, $locale)),
            htmlspecialchars($this->translator->trans('notifications.section_reported_images', [], null, $locale)),
            htmlspecialchars($reportedImage),
        );
    }
}
