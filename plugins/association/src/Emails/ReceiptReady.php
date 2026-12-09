<?php declare(strict_types=1);

namespace Plugin\Association\Emails;

use App\Emails\MockSample;
use Override;

readonly class ReceiptReady extends AbstractFinance
{
    public const string IDENTIFIER = 'association_receipt_ready';
    public const array VARIABLES = ['name', 'association', 'number', 'total', 'link', 'host', 'lang', 'greeting'];

    #[Override]
    public function getIdentifier(): string
    {
        return self::IDENTIFIER;
    }

    #[Override]
    public function getTriggerLabel(): string
    {
        return 'association_email.trigger_receipt_ready';
    }

    #[Override]
    protected function mock(MockSample $sample): array
    {
        return [
            'number' => '2026/0001',
            'total' => '100,00 EUR',
            'link' => $sample->url,
        ];
    }
}
