<?php declare(strict_types=1);

namespace Plugin\Association\Emails;

use App\Emails\MockSample;
use Override;

readonly class PreNotification extends AbstractFinance
{
    public const string IDENTIFIER = 'association_pre_notification';
    public const array VARIABLES = ['name', 'association', 'total', 'dueOn', 'mandateReference', 'creditorId', 'account', 'lines', 'host', 'lang', 'greeting'];
    public const array HTML_VARIABLES = ['lines'];

    #[Override]
    public function getIdentifier(): string
    {
        return self::IDENTIFIER;
    }

    #[Override]
    public function getTriggerLabel(): string
    {
        return 'association_email.trigger_pre_notification';
    }

    #[Override]
    protected function mock(MockSample $sample): array
    {
        return [
            'total' => '60,00 EUR',
            'dueOn' => $sample->eventDate,
            'mandateReference' => 'M-12-M1',
            'creditorId' => 'DE98ZZZ09999999999',
            'account' => 'DE89 **** **** **** **30 00',
            'lines' => '<ul><li>M-12-4: ' . htmlspecialchars($sample->eventTitle) . ' - 60,00 EUR</li></ul>',
        ];
    }
}
