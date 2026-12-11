<?php declare(strict_types=1);

namespace App\Emails\Types;

use App\Emails\EmailAbstract;
use App\Emails\Guard\Rule\NotificationToggleEnabledRule;
use App\Emails\Guard\Rule\RecipientNotBlocklistedRule;
use App\Emails\Guard\Rule\RecipientUserPresentRule;
use App\Emails\Guard\Rule\UserNotificationsMasterToggleRule;
use App\Emails\MockSampleFactory;
use App\Entity\Topic;
use App\Entity\User;
use App\Enum\EmailType;
use App\Service\Config\ConfigService;
use Module\Email\Contract\BlocklistInterface;
use Module\Email\Contract\MailerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;

readonly class TopicReplyEmail extends EmailAbstract
{
    public function __construct(
        BlocklistInterface $blocklist,
        MockSampleFactory $samples,
        MailerInterface $mailer,
        private ConfigService $config,
    ) {
        parent::__construct($blocklist, $samples, $mailer);
    }

    public function getIdentifier(): string
    {
        return EmailType::TopicReply->value;
    }

    public function getTriggerLabel(): string
    {
        return 'admin_email_templates.trigger_topic_reply';
    }

    public function getDisplayMockData(string $locale): array
    {
        $sample = $this->samples->create($locale);

        return [
            'subject' => sprintf('%s replied in %s', $sample->senderName, $sample->eventTitle),
            'context' => [
                'username' => $sample->recipientName,
                'authorName' => $sample->senderName,
                'topicId' => $sample->eventId,
                'topicTitle' => $sample->eventTitle,
                'unsubscribePath' => sprintf('townhall/forum/%d/unsubscribe/1/0000', $sample->eventId),
                'host' => $sample->host,
                'lang' => $locale,
            ],
        ];
    }

    public function getGuardRules(): array
    {
        return [
            new RecipientUserPresentRule(),
            new UserNotificationsMasterToggleRule(),
            new NotificationToggleEnabledRule('forumReplies'),
            new RecipientNotBlocklistedRule($this->blocklist),
        ];
    }

    public function getOrigin(array $context): ?object
    {
        $topic = $context['topic'] ?? null;

        return $topic instanceof Topic ? $topic : null;
    }

    public function compose(array $context): array
    {
        /** @var User $user */
        $user = $context['user'];
        /** @var Topic $topic */
        $topic = $context['topic'];

        $email = new TemplatedEmail();
        $email->from($this->config->getMailerAddress());
        $email->to((string) $user->getEmail());
        $email->locale($user->getLocale());
        $email->context([
            'username' => $user->getName(),
            'authorName' => (string) ($context['authorName'] ?? ''),
            'topicId' => $topic->getId(),
            'topicTitle' => (string) $topic->getTitle(),
            'unsubscribePath' => (string) ($context['unsubscribePath'] ?? ''),
            'lang' => $user->getLocale(),
        ]);

        return [$email];
    }
}
