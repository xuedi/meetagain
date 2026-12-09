<?php declare(strict_types=1);

namespace Plugin\Association\Emails;

use App\Emails\MockSample;
use Override;

readonly class DeclarationRequest extends AbstractFinance
{
    public const string IDENTIFIER = 'association_declaration_request';
    public const array VARIABLES = ['name', 'association', 'year', 'kind', 'link', 'host', 'lang', 'greeting'];

    #[Override]
    public function getIdentifier(): string
    {
        return self::IDENTIFIER;
    }

    #[Override]
    public function getTriggerLabel(): string
    {
        return 'association_email.trigger_declaration_request';
    }

    #[Override]
    protected function mock(MockSample $sample): array
    {
        return [
            'year' => '2027',
            'kind' => 'Übungsleiterpauschale',
            'link' => $sample->url,
        ];
    }
}
