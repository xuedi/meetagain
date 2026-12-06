<?php declare(strict_types=1);

namespace Module\Email\Internal\Controller;

use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\Actions\AdminTopActionButton;
use App\Admin\Top\Actions\AdminTopActionDropdown;
use App\Admin\Top\Actions\AdminTopActionDropdownOption;
use App\Admin\Top\Actions\AdminTopActionForm;
use App\Admin\Top\AdminTop;
use App\Admin\Top\Infos\AdminTopInfoHtml;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Module\Email\Contract\EmailInterface;
use Module\Email\Contract\QueueStatus;
use Module\Email\Internal\Delivery\ProviderChain;
use Module\Email\Internal\Delivery\StatusSyncService;
use Module\Email\Internal\Entity\EmailQueue;
use Module\Email\Internal\LayoutRenderer;
use Module\Email\Internal\Sendlog;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/email/sendlog')]
#[IsGranted('ROLE_ADMIN')]
final class SendlogController extends AbstractEmailController implements AdminNavigationInterface, AdminTabsInterface
{
    private const string DEFAULT_RANGE = '24h';
    private const int LIST_LIMIT = 5000;

    /** @var array<string, string|null> */
    private const array RANGE_OFFSETS = [
        '1h' => '-1 hour',
        '24h' => '-24 hours',
        '1w' => '-1 week',
        '1m' => '-1 month',
        'all' => null,
    ];

    /** @var list<QueueStatus> */
    private const array PROBLEM_STATUSES = [QueueStatus::Failed, QueueStatus::Late];

    /** @param iterable<EmailInterface> $emailTypes */
    public function __construct(
        TranslatorInterface $translator,
        #[AutowireIterator(EmailInterface::class)]
        private readonly iterable $emailTypes,
        private readonly Sendlog $sendlog,
        private readonly ProviderChain $provider,
        private readonly StatusSyncService $syncService,
        private readonly LayoutRenderer $layoutRenderer,
        private readonly EntityManagerInterface $em,
    ) {
        parent::__construct($translator, 'sendlog');
    }

    #[Route('', name: 'app_admin_email_sendlog')]
    public function sendlog(Request $request): Response
    {
        $range = $request->query->getString('range', self::DEFAULT_RANGE);
        if (!array_key_exists($range, self::RANGE_OFFSETS)) {
            $range = self::DEFAULT_RANGE;
        }
        $rangeOffset = self::RANGE_OFFSETS[$range];
        $since = $rangeOffset !== null ? new DateTimeImmutable($rangeOffset) : null;

        $templateValue = $request->query->getString('template');
        $template = in_array($templateValue, $this->knownIdentifiers(), true) ? $templateValue : null;

        $recipient = trim($request->query->getString('recipient'));
        $recipient = $recipient !== '' ? $recipient : null;

        $emails = $this->sendlog->findRows(self::LIST_LIMIT, $since, $template, $recipient);
        $totalCount = $this->sendlog->countAll();
        $rangeCount = $this->sendlog->countFiltered($since, $template, $recipient);
        $problemCount = $this->sendlog->countFiltered($since, $template, $recipient, self::PROBLEM_STATUSES);

        $actions = [];
        if ($this->provider->isAvailable()) {
            $actions[] = new AdminTopActionForm(
                label: $this->translator->trans('admin_email_sendlog.button_sync'),
                target: $this->generateUrl('app_admin_email_sendlog_sync'),
                csrfTokenId: 'app_admin_email_sendlog_sync',
                icon: 'rotate',
                variant: 'is-warning',
            );
        }
        $actions[] = $this->buildTemplateDropdown($template, $range, $recipient, $since);
        $actions[] = $this->buildRangeDropdown($range, $template, $recipient);
        if ($recipient !== null) {
            $actions[] = new AdminTopActionButton(
                label: $this->translator->trans('admin_email_sendlog.remove_recipient_filter', [
                    '%email%' => $recipient,
                ]),
                target: $this->generateUrl('app_admin_email_sendlog', $this->preserveParams($range, $template, null)),
                icon: 'xmark',
            );
        }

        $adminTop = new AdminTop(info: $this->buildInfo($totalCount, $rangeCount, $problemCount, $since, $template, $recipient), actions: $actions);

        return $this->render('@Email/admin/sendlog/list.html.twig', [
            'active' => 'email',
            'emails' => $emails,
            'currentRange' => $range,
            'defaultRange' => self::DEFAULT_RANGE,
            'currentTemplate' => $template,
            'recipientFilter' => $recipient,
            'adminTop' => $adminTop,
            'adminTabs' => $this->getTabs(),
        ]);
    }

    #[Route('/{id}', name: 'app_admin_email_sendlog_show', requirements: ['id' => '\d+'])]
    public function show(EmailQueue $email): Response
    {
        $adminTop = new AdminTop(info: $this->buildShowInfo($email), actions: $this->buildShowActions($email));

        return $this->render('@Email/admin/sendlog/show.html.twig', [
            'active' => 'email',
            'email' => $email,
            'preview' => $this->layoutRenderer->wrap($email),
            'adminTop' => $adminTop,
            'adminTabs' => $this->getTabs(),
        ]);
    }

    #[Route('/{id}/clear-cap', name: 'app_admin_email_sendlog_clear_cap', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function clearCap(EmailQueue $email, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('app_admin_email_sendlog_clear_cap' . $email->getId(), (string) $request->request->get('_token'))) {
            throw new BadRequestHttpException('Invalid CSRF token.');
        }

        $email->setMaxSendBy(null);
        $email->setStatus(QueueStatus::Pending);
        $email->setErrorMessage(null);
        $this->em->flush();

        $this->addFlash('success', $this->translator->trans('admin_email_sendlog.flash_cap_cleared'));

        return $this->redirectToRoute('app_admin_email_sendlog_show', ['id' => $email->getId()]);
    }

    #[Route('/sync', name: 'app_admin_email_sendlog_sync', methods: ['POST'])]
    public function sync(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('app_admin_email_sendlog_sync', (string) $request->request->get('_token'))) {
            throw new BadRequestHttpException('Invalid CSRF token.');
        }

        $result = $this->syncService->syncPending(200);

        if ($result->available) {
            $this->addFlash('success', $this->translator->trans('admin_email_sendlog.flash_sync_success', [
                '%updated%' => $result->updated,
                '%checked%' => $result->checked,
            ]));
        }
        if (!$result->available) {
            $this->addFlash('warning', $this->translator->trans('admin_email_sendlog.flash_provider_not_configured'));
        }

        return $this->redirectToRoute('app_admin_email_sendlog');
    }

    /**
     * @return list<AdminTopInfoHtml>
     */
    private function buildInfo(int $totalCount, int $rangeCount, int $problemCount, ?DateTimeImmutable $since, ?string $template, ?string $recipient): array
    {
        $info = [
            new AdminTopInfoHtml(sprintf('<strong>%d</strong>&nbsp;%s', $totalCount, $this->translator->trans('admin_email_sendlog.summary_total'))),
        ];

        $hasFilter = $since !== null || $template !== null || $recipient !== null;
        if ($hasFilter) {
            $info[] = new AdminTopInfoHtml(sprintf('<strong>%d</strong>&nbsp;%s', $rangeCount, $this->translator->trans('admin_logs.summary_in_range')));
        }

        if ($problemCount > 0) {
            $info[] = new AdminTopInfoHtml(sprintf(
                '<span class="tag is-danger is-medium">%d&nbsp;%s</span>',
                $problemCount,
                $this->translator->trans('admin_email_sendlog.summary_failed'),
            ));
        } else {
            $info[] = new AdminTopInfoHtml(sprintf(
                '<span class="tag is-success is-medium">%s</span>',
                $this->translator->trans('admin_email_sendlog.summary_all_delivered'),
            ));
        }

        return $info;
    }

    private function buildTemplateDropdown(?string $current, string $range, ?string $recipient, ?DateTimeImmutable $since): AdminTopActionDropdown
    {
        $options = [
            new AdminTopActionDropdownOption(
                label: $this->translator->trans('admin_email_sendlog.template_filter_all'),
                target: $this->generateUrl('app_admin_email_sendlog', $this->preserveParams($range, null, $recipient)),
                isActive: $current === null,
            ),
        ];
        foreach ($this->knownIdentifiers() as $identifier) {
            $options[] = new AdminTopActionDropdownOption(
                label: $this->humanizeTemplate($identifier),
                target: $this->generateUrl('app_admin_email_sendlog', $this->preserveParams($range, $identifier, $recipient)),
                isActive: $current === $identifier,
                count: $this->sendlog->countFiltered($since, $identifier, $recipient),
            );
        }

        $label = $current === null ? $this->translator->trans('admin_email_sendlog.template_filter_all') : $this->humanizeTemplate($current);

        return new AdminTopActionDropdown(
            label: sprintf('%s %s', $this->translator->trans('admin_email_sendlog.template_filter_label'), $label),
            options: $options,
            icon: 'envelope',
        );
    }

    private function buildRangeDropdown(string $current, ?string $template, ?string $recipient): AdminTopActionDropdown
    {
        $options = [];
        foreach (self::RANGE_OFFSETS as $key => $offset) {
            $optionSince = $offset !== null ? new DateTimeImmutable($offset) : null;
            $options[] = new AdminTopActionDropdownOption(
                label: $this->translator->trans('admin_logs.range_' . $key),
                target: $this->generateUrl('app_admin_email_sendlog', $this->preserveParams($key, $template, $recipient)),
                isActive: $key === $current,
                count: $this->sendlog->countFiltered($optionSince, $template, $recipient),
            );
        }

        return new AdminTopActionDropdown(
            label: sprintf('%s %s', $this->translator->trans('admin_logs.range_label'), $this->translator->trans('admin_logs.range_' . $current)),
            options: $options,
            icon: 'clock',
        );
    }

    /**
     * @return array<string, string>
     */
    private function preserveParams(string $range, ?string $template, ?string $recipient): array
    {
        $params = [];
        if ($range !== self::DEFAULT_RANGE) {
            $params['range'] = $range;
        }
        if ($template !== null && $template !== '') {
            $params['template'] = $template;
        }
        if ($recipient !== null && $recipient !== '') {
            $params['recipient'] = $recipient;
        }

        return $params;
    }

    private function humanizeTemplate(string $value): string
    {
        return ucwords(str_replace('_', ' ', $value));
    }

    /** @return list<string> */
    private function knownIdentifiers(): array
    {
        $identifiers = [];
        foreach ($this->emailTypes as $emailType) {
            $identifiers[] = $emailType->getIdentifier();
        }
        sort($identifiers);

        return $identifiers;
    }

    /**
     * @return list<AdminTopInfoHtml>
     */
    private function buildShowInfo(EmailQueue $email): array
    {
        $statusValue = $email->getStatus()->value;
        $statusVariant = match ($email->getStatus()) {
            QueueStatus::Sent => 'is-success',
            QueueStatus::Failed => 'is-danger',
            QueueStatus::Late => 'is-warning',
            QueueStatus::Pending => 'is-light',
        };

        $createdAt = $email->getCreatedAt()?->format('Y-m-d H:i:s') ?? '';
        $info = [
            new AdminTopInfoHtml(sprintf('<strong>%s</strong>', $createdAt)),
            new AdminTopInfoHtml(sprintf(
                '<span class="tag %s is-medium">%s</span>',
                $statusVariant,
                htmlspecialchars($statusValue, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            )),
        ];
        if ($email->getRecipient() !== null) {
            $info[] = new AdminTopInfoHtml(sprintf('<span class="has-text-grey">%s</span>', htmlspecialchars(
                $email->getRecipient(),
                ENT_QUOTES | ENT_HTML5,
                'UTF-8',
            )));
        }

        return $info;
    }

    /**
     * @return list<AdminTopActionButton>
     */
    private function buildShowActions(EmailQueue $email): array
    {
        $actions = [];

        $isCapBlocked =
            $email->getStatus() === QueueStatus::Late
            || $email->getMaxSendBy() !== null && $email->getStatus() === QueueStatus::Pending && $email->getMaxSendBy() < new DateTimeImmutable();

        if ($isCapBlocked) {
            $actions[] = new AdminTopActionForm(
                label: $this->translator->trans('admin_email_sendlog.button_clear_cap_retry'),
                target: $this->generateUrl('app_admin_email_sendlog_clear_cap', ['id' => $email->getId()]),
                csrfTokenId: 'app_admin_email_sendlog_clear_cap' . $email->getId(),
                icon: 'redo',
                variant: 'is-warning',
            );
        }

        $actions[] = new AdminTopActionButton(
            label: $this->translator->trans('global.button_back'),
            target: $this->generateUrl('app_admin_email_sendlog'),
            icon: 'arrow-left',
        );

        return $actions;
    }
}
