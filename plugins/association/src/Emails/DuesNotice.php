<?php declare(strict_types=1);

namespace Plugin\Association\Emails;

use App\Emails\MockSample;
use Override;

readonly class DuesNotice extends AbstractFinance
{
    public const string IDENTIFIER = 'association_dues_notice';
    public const array VARIABLES = ['name', 'association', 'total', 'dueOn', 'reference', 'account', 'lines', 'host', 'lang', 'greeting'];
    public const array HTML_VARIABLES = ['lines'];

    #[Override]
    public function getIdentifier(): string
    {
        return self::IDENTIFIER;
    }

    #[Override]
    public function getTriggerLabel(): string
    {
        return 'association_email.trigger_dues_notice';
    }

    #[Override]
    protected function mock(MockSample $sample): array
    {
        return [
            'total' => '60,00 EUR',
            'dueOn' => $sample->eventDate,
            'reference' => 'M-12-4',
            'account' => 'DE89 3704 0044 0532 0130 00',
            'lines' => '<ul><li>M-12-4: ' . htmlspecialchars($sample->eventTitle) . ' - 60,00 EUR</li></ul>',
        ];
    }
}
