<?php declare(strict_types=1);

namespace Plugin\Association\Emails;

use App\Emails\MockSample;
use Override;

readonly class MandateCopy extends AbstractFinance
{
    public const string IDENTIFIER = 'association_mandate_copy';
    public const array VARIABLES = [
        'name',
        'association',
        'reference',
        'creditorId',
        'holder',
        'account',
        'signedOn',
        'mandateText',
        'host',
        'lang',
        'greeting',
    ];

    #[Override]
    public function getIdentifier(): string
    {
        return self::IDENTIFIER;
    }

    #[Override]
    public function getTriggerLabel(): string
    {
        return 'association_email.trigger_mandate_copy';
    }

    #[Override]
    protected function mock(MockSample $sample): array
    {
        return [
            'reference' => 'M-12-M1',
            'creditorId' => 'DE98ZZZ09999999999',
            'holder' => $sample->recipientName,
            'account' => 'DE89 **** **** **** **30 00',
            'signedOn' => $sample->eventDate,
            'mandateText' => $sample->eventTitle,
        ];
    }
}
