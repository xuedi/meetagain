<?php declare(strict_types=1);

namespace Plugin\Association\Emails;

use App\Emails\MockSample;
use Override;

readonly class Reminder extends AbstractFinance
{
    public const string IDENTIFIER = 'association_reminder';
    public const array VARIABLES = ['name', 'association', 'level', 'total', 'account', 'lines', 'host', 'lang', 'greeting'];
    public const array HTML_VARIABLES = ['lines'];

    #[Override]
    public function getIdentifier(): string
    {
        return self::IDENTIFIER;
    }

    #[Override]
    public function getTriggerLabel(): string
    {
        return 'association_email.trigger_reminder';
    }

    #[Override]
    protected function mock(MockSample $sample): array
    {
        return [
            'level' => '1',
            'total' => '60,00 EUR',
            'account' => 'DE89 3704 0044 0532 0130 00',
            'lines' => '<ul><li>M-12-4: ' . htmlspecialchars($sample->eventTitle) . ' - 60,00 EUR</li></ul>',
        ];
    }
}
