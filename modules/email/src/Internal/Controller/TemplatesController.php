<?php declare(strict_types=1);

namespace Module\Email\Internal\Controller;

use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Section\AdminCollapsibleSection;
use App\Admin\Section\Items\AdminSectionLinkItem;
use App\Admin\Section\Items\AdminSectionTextItem;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\Actions\AdminTopActionButton;
use App\Admin\Top\Actions\AdminTopActionForm;
use App\Admin\Top\AdminTop;
use App\Admin\Top\Infos\AdminTopInfoHtml;
use App\Admin\Top\Infos\AdminTopInfoText;
use App\Service\Config\LanguageService;
use Module\Email\Contract\EmailInterface;
use Module\Email\Internal\EmailQueueInterface;
use Module\Email\Internal\EmailTemplateService;
use Module\Email\Internal\Entity\EmailTemplate;
use Module\Email\Internal\Form\EmailTemplateType;
use Module\Email\Internal\LayoutRenderer;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/email/templates')]
#[IsGranted('ROLE_ADMIN')]
final class TemplatesController extends AbstractEmailController implements AdminNavigationInterface, AdminTabsInterface
{
    /**
     * @param iterable<EmailInterface> $emailTypes
     */
    public function __construct(
        TranslatorInterface $translator,
        #[AutowireIterator(EmailInterface::class)]
        private readonly iterable $emailTypes,
        private readonly EmailTemplateService $templateService,
        private readonly LanguageService $languageService,
        private readonly EmailQueueInterface $emailQueue,
        private readonly LayoutRenderer $layoutRenderer,
    ) {
        parent::__construct($translator, 'templates');
    }

    #[Route('', name: 'app_admin_email_templates')]
    public function templates(): Response
    {
        $templates = $this->templateService->listTemplates();
        $templatesByIdentifier = $this->buildTemplatesByMockKey($templates);
        $language = $this->languageService->getAdminFilteredEnabledCodes()[0];

        $emails = [];
        foreach ($this->emailTypes as $emailType) {
            $identifier = $emailType->getIdentifier();
            $dbTemplate = $templatesByIdentifier[$identifier] ?? null;
            $mail = $dbTemplate !== null ? $this->emailQueue->preview($emailType, $language) : null;
            $right = $dbTemplate !== null
                ? [new AdminSectionLinkItem(
                    href: $this->generateUrl('app_admin_email_templates_edit', ['id' => $dbTemplate->getId()]),
                    icon: 'edit',
                    title: $this->translator->trans('admin_email_templates.button_preview'),
                )]
                : [];
            $emails[$identifier] = [
                'subject' => $mail?->getSubject(),
                'context' => $mail?->getContext() ?? [],
                'preview' => $mail !== null ? $this->layoutRenderer->wrap($mail) : null,
                'section' => new AdminCollapsibleSection(
                    id: 'email-section-' . $identifier,
                    left: [
                        new AdminSectionTextItem($identifier),
                        new AdminSectionTextItem($this->translator->trans($emailType->getTriggerLabel()), 'has-text-grey is-size-7 ml-3'),
                    ],
                    right: $right,
                    openByDefault: false,
                ),
            ];
        }

        $adminTop = new AdminTop(info: [new AdminTopInfoText($this->translator->trans('admin_email_templates.intro'))]);

        return $this->render('@Email/admin/templates/list.html.twig', [
            'active' => 'email',
            'emails' => $emails,
            'adminTop' => $adminTop,
            'adminTabs' => $this->getTabs(),
        ]);
    }

    #[Route('/{id}/edit', name: 'app_admin_email_templates_edit', methods: ['GET', 'POST'])]
    public function templatesEdit(Request $request, EmailTemplate $template): Response
    {
        $form = $this->createForm(EmailTemplateType::class, $template);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $contentByLanguage = [];
            foreach ($this->languageService->getAdminFilteredEnabledCodes() as $languageCode) {
                $contentByLanguage[$languageCode] = [
                    'subject' => $form->get("subject-{$languageCode}")->getData(),
                    'body' => $form->get("body-{$languageCode}")->getData(),
                ];
            }
            $this->templateService->saveTranslations($template, $contentByLanguage);

            $this->addFlash('success', $this->translator->trans('admin_email_templates.flash_saved'));

            return $this->redirectToRoute('app_admin_email_templates_edit', ['id' => $template->getId()]);
        }

        $identifierHtml = htmlspecialchars((string) $template->getIdentifier(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $adminTop = new AdminTop(info: [
            new AdminTopInfoHtml(sprintf('<strong>%s</strong>', $identifierHtml)),
        ], actions: [
            new AdminTopActionForm(
                label: $this->translator->trans('admin_email_templates.button_reset'),
                target: $this->generateUrl('app_admin_email_templates_reset', ['id' => $template->getId()]),
                csrfTokenId: 'admin_email_templates_reset' . $template->getId(),
                icon: 'rotate-left',
                variant: 'is-warning',
                confirm: $this->translator->trans('admin_email_templates.confirm_reset'),
            ),
            new AdminTopActionButton(
                label: $this->translator->trans('admin_email_templates.button_preview'),
                target: $this->generateUrl('app_admin_email_templates_preview', ['id' => $template->getId()]),
                icon: 'eye',
            ),
            new AdminTopActionButton(
                label: $this->translator->trans('global.button_back'),
                target: $this->generateUrl('app_admin_email_templates'),
                icon: 'arrow-left',
            ),
        ]);

        return $this->render('@Email/admin/templates/edit.html.twig', [
            'active' => 'email',
            'form' => $form,
            'template' => $template,
            'languages' => $this->languageService->getAdminFilteredEnabledCodes(),
            'adminTop' => $adminTop,
            'adminTabs' => $this->getTabs(),
        ]);
    }

    #[Route('/{id}/preview', name: 'app_admin_email_templates_preview')]
    public function templatesPreview(Request $request, EmailTemplate $template): Response
    {
        $emailType = $this->findType((string) $template->getIdentifier());
        if (!$emailType instanceof EmailInterface) {
            throw $this->createNotFoundException();
        }

        $languages = $this->languageService->getAdminFilteredEnabledCodes();
        $requested = $request->query->getString('lang');
        $language = in_array($requested, $languages, true) ? $requested : $languages[0];
        $mail = $this->emailQueue->preview($emailType, $language);

        $identifierHtml = htmlspecialchars((string) $template->getIdentifier(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $adminTop = new AdminTop(info: [
            new AdminTopInfoHtml(sprintf('<strong>%s</strong>', $identifierHtml)),
            new AdminTopInfoText($this->translator->trans('admin_email_templates.preview_mock_notice')),
        ], actions: [
            new AdminTopActionButton(
                label: $this->translator->trans('global.button_back'),
                target: $this->generateUrl('app_admin_email_templates_edit', ['id' => $template->getId()]),
                icon: 'arrow-left',
            ),
        ]);

        return $this->render('@Email/admin/templates/preview.html.twig', [
            'active' => 'email',
            'template' => $template,
            'subject' => $mail->getSubject(),
            'preview' => $this->layoutRenderer->wrap($mail),
            'context' => $mail->getContext(),
            'currentLanguage' => $language,
            'languages' => $languages,
            'adminTop' => $adminTop,
            'adminTabs' => $this->getTabs(),
        ]);
    }

    #[Route('/{id}/reset', name: 'app_admin_email_templates_reset', methods: ['POST'])]
    public function templatesReset(Request $request, EmailTemplate $template): Response
    {
        if (!$this->isCsrfTokenValid('admin_email_templates_reset' . $template->getId(), (string) $request->request->get('_token'))) {
            throw new BadRequestHttpException('Invalid CSRF token.');
        }

        $identifier = $template->getIdentifier();

        $contentByLanguage = [];
        foreach ($this->languageService->getAdminFilteredEnabledCodes() as $languageCode) {
            $langDefaults = $this->templateService->getDefaultTemplates($languageCode);

            if (!isset($langDefaults[$identifier])) {
                continue;
            }

            $contentByLanguage[$languageCode] = [
                'subject' => $langDefaults[$identifier]['subject'],
                'body' => $langDefaults[$identifier]['body'],
            ];
        }
        $this->templateService->saveTranslations($template, $contentByLanguage);

        $this->addFlash('success', $this->translator->trans('admin_email_templates.flash_reset'));

        return $this->redirectToRoute('app_admin_email_templates_edit', ['id' => $template->getId()]);
    }

    /**
     * @param EmailTemplate[] $templates
     *
     * @return array<string, EmailTemplate>
     */
    private function buildTemplatesByMockKey(array $templates): array
    {
        $result = [];
        foreach ($templates as $template) {
            $result[$template->getIdentifier()] = $template;
        }

        return $result;
    }

    private function findType(string $identifier): ?EmailInterface
    {
        foreach ($this->emailTypes as $emailType) {
            if ($emailType->getIdentifier() === $identifier) {
                return $emailType;
            }
        }

        return null;
    }
}
