<?php declare(strict_types=1);

namespace Plugin\Association\Controller\Admin;

use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\Actions\AdminTopActionButton;
use App\Admin\Top\AdminTop;
use App\Admin\Top\Infos\AdminTopInfoHtml;
use App\Admin\Top\Infos\AdminTopInfoText;
use App\DateFormat\Kind;
use App\DateFormat\Preference;
use App\Entity\User;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\PrivacyNotice;
use Plugin\Association\Form\PrivacyType;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Service\BylawsService;
use Plugin\Association\Service\ExportService;
use Plugin\Association\Service\ImportService;
use Plugin\Association\Service\OrganizationService;
use Plugin\Association\Service\PrivacyService;
use Plugin\Association\Service\RegisterService;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\SubmitButton;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/association/privacy')]
#[IsGranted(RegisterChecker::READ_ATTRIBUTE)]
final class PrivacyController extends AbstractTabController implements AdminNavigationInterface, AdminTabsInterface
{
    public function __construct(
        TranslatorInterface $translator,
        private readonly OrganizationService $organizations,
        private readonly PrivacyService $privacy,
        private readonly ExportService $exports,
        private readonly ImportService $imports,
        private readonly RegisterService $register,
        private readonly BylawsService $bylaws,
        private readonly Preference $datePreference,
    ) {
        parent::__construct($translator, 'privacy');
    }

    #[Route('', name: 'app_admin_association_privacy', methods: ['GET', 'POST'])]
    public function settings(Request $request): Response
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return $this->redirectToRoute('app_admin_association_organization');
        }

        $form = $this->createForm(PrivacyType::class, $organization, ['disabled' => !$this->mayManage($request)]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->privacy->saveSettings($organization);

            return $this->redirectToRoute('app_admin_association_privacy');
        }

        $notice = $this->privacy->latest($organization);
        $actions = [
            new AdminTopActionButton(
                label: $this->translator->trans('association_admin_privacy.button_notice'),
                target: $this->generateUrl('app_admin_association_privacy_notice'),
                icon: 'file-shield',
                variant: $notice === null ? 'is-warning' : null,
            ),
            new AdminTopActionButton(
                label: $this->translator->trans('association_admin_privacy.button_record'),
                target: $this->generateUrl('app_admin_association_privacy_record'),
                icon: 'clipboard-list',
            ),
            new AdminTopActionButton(
                label: $this->translator->trans('association_admin_privacy.button_exports'),
                target: $this->generateUrl('app_admin_association_privacy_exports'),
                icon: 'file-export',
            ),
        ];

        return $this->render('@Association/admin/privacy/settings.html.twig', [
            'active' => $this->active(),
            'form' => $form,
            'notice' => $notice,
            'retentionYears' => $this->register->retentionYears($organization),
            'ownRetention' => $organization->getFormerRetentionYears() !== null,
            'rulebookRetention' => $this->bylaws->rulebook($organization)->formerRetentionYears(),
            'withoutNotice' => $this->privacy->countWithoutNotice($organization),
            'adminTabs' => $this->getTabs(),
            'adminTop' => new AdminTop(info: $this->organizationInfo($organization), actions: $actions),
        ]);
    }

    #[Route('/record', name: 'app_admin_association_privacy_record', methods: ['GET'])]
    public function record(): Response
    {
        $organization = $this->requireOrganization();

        return $this->render('@Association/admin/privacy/record.html.twig', [
            'active' => $this->active(),
            'organization' => $organization,
            'activities' => $this->privacy->activities(),
            'retentionYears' => $this->register->retentionYears($organization),
            'today' => $this->register->today(),
            'adminTabs' => $this->getTabs(),
            'adminTop' => new AdminTop(info: [
                ...$this->organizationInfo($organization),
                new AdminTopInfoText($this->translator->trans('association_admin_privacy.info_as_of', [
                    '%date%' => $this->datePreference->display($this->register->today(), Kind::Date),
                ])),
            ], actions: [$this->back()]),
        ]);
    }

    #[Route('/notice', name: 'app_admin_association_privacy_notice', methods: ['GET', 'POST'])]
    public function notice(Request $request): Response
    {
        $organization = $this->requireOrganization();
        $locales = $this->privacy->locales();
        $locale = (string) $request->query->get('locale', $request->getLocale());
        if (!in_array($locale, $locales, true)) {
            $locale = $locales[0] ?? $request->getLocale();
        }

        $form = $this->noticeForm($organization, $locales, $locale, !$this->mayManage($request));
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{locale: string, addendum: ?string} $data */
            $data = $form->getData();
            $this->privacy->saveAddendum($organization, $data['addendum']);
            if ($this->clicked($form, 'publish')) {
                $this->privacy->publish($organization, $data['locale'], $this->actor());
            }

            return $this->redirectToRoute('app_admin_association_privacy_notice', ['locale' => $data['locale']]);
        }

        $notice = $this->privacy->latest($organization);
        $actions = [];
        if ($notice !== null) {
            $actions[] = new AdminTopActionButton(
                label: $this->translator->trans('association_admin_privacy.button_public'),
                target: $this->generateUrl('app_association_privacy'),
                icon: 'eye',
            );
        }
        $actions[] = $this->back();

        return $this->render('@Association/admin/privacy/notice.html.twig', [
            'active' => $this->active(),
            'form' => $form,
            'draft' => $this->privacy->render($organization, $locale),
            'versions' => $this->privacy->versions($organization),
            'adminTabs' => $this->getTabs(),
            'adminTop' => new AdminTop(info: $this->noticeInfo($notice), actions: $actions),
        ]);
    }

    #[Route('/notice/{version}', name: 'app_admin_association_privacy_notice_show', requirements: ['version' => '\d+'], methods: ['GET'])]
    public function showNotice(int $version): Response
    {
        $notice = $this->privacy->find($this->requireOrganization(), $version);
        if ($notice === null) {
            throw $this->createNotFoundException('No such privacy notice version in the current association.');
        }

        return $this->render('@Association/admin/privacy/show.html.twig', [
            'active' => $this->active(),
            'notice' => $notice,
            'adminTabs' => $this->getTabs(),
            'adminTop' => new AdminTop(info: $this->noticeInfo($notice), actions: [new AdminTopActionButton(
                label: $this->translator->trans('global.button_back'),
                target: $this->generateUrl('app_admin_association_privacy_notice'),
                icon: 'arrow-left',
            )]),
        ]);
    }

    #[Route('/exports', name: 'app_admin_association_privacy_exports', methods: ['GET'])]
    public function exports(): Response
    {
        $organization = $this->requireOrganization();
        $log = $this->exports->logOf($organization);
        $summary = htmlspecialchars($this->translator->trans('association_admin_privacy.summary_exports'));
        $info = [new AdminTopInfoHtml(sprintf('<strong>%d</strong>&nbsp;%s', count($log), $summary))];

        return $this->render('@Association/admin/privacy/exports.html.twig', [
            'active' => $this->active(),
            'exports' => $log,
            'imports' => $this->imports->logOf($organization),
            'adminTabs' => $this->getTabs(),
            'adminTop' => new AdminTop(info: $info, actions: [$this->back()]),
        ]);
    }

    /**
     * @param list<string> $locales
     */
    private function noticeForm(Organization $organization, array $locales, string $locale, bool $disabled): FormInterface
    {
        $builder = $this
            ->createFormBuilder(['locale' => $locale, 'addendum' => $organization->getNoticeAddendum()], ['disabled' => $disabled])
            ->add('locale', ChoiceType::class, [
                'label' => 'association_admin_privacy.field_locale',
                'help' => 'association_admin_privacy.help_locale',
                'choices' => array_combine($locales, $locales),
                'choice_translation_domain' => false,
                'constraints' => [new NotBlank()],
            ])
            ->add('addendum', TextareaType::class, [
                'label' => 'association_admin_privacy.field_addendum',
                'help' => 'association_admin_privacy.help_addendum',
                'required' => false,
                'attr' => ['rows' => 4],
                'constraints' => [new Length(max: PrivacyType::TEXT_MAX_LENGTH)],
            ])
            ->add('preview', SubmitType::class, ['label' => 'association_admin_privacy.button_preview'])
            ->add('publish', SubmitType::class, ['label' => 'association_admin_privacy.button_publish']);

        return $builder->getForm();
    }

    /**
     * @return list<AdminTopInfoHtml>
     */
    private function organizationInfo(Organization $organization): array
    {
        $name = htmlspecialchars($organization->getName());

        return [new AdminTopInfoHtml(sprintf('<strong>%s</strong>', $name))];
    }

    /**
     * @return list<AdminTopInfoHtml>
     */
    private function noticeInfo(?PrivacyNotice $notice): array
    {
        if ($notice === null) {
            $unpublished = htmlspecialchars($this->translator->trans('association_admin_privacy.tag_unpublished'));

            return [new AdminTopInfoHtml(sprintf('<span class="tag is-warning is-medium">%s</span>', $unpublished))];
        }

        $version = $this->translator->trans('association_admin_privacy.info_version', [
            '%version%' => $notice->getVersion(),
            '%date%' => $this->datePreference->display($notice->getPublishedOn(), Kind::Date),
            '%locale%' => $notice->getLocale(),
        ]);

        return [new AdminTopInfoHtml(sprintf('<strong>%s</strong>', htmlspecialchars($version)))];
    }

    private function back(): AdminTopActionButton
    {
        return new AdminTopActionButton(
            label: $this->translator->trans('global.button_back'),
            target: $this->generateUrl('app_admin_association_privacy'),
            icon: 'arrow-left',
        );
    }

    private function requireOrganization(): Organization
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            throw $this->createNotFoundException('No association in the current scope.');
        }

        return $organization;
    }

    private function clicked(FormInterface $form, string $button): bool
    {
        $field = $form->get($button);

        return $field instanceof SubmitButton && $field->isClicked();
    }

    private function actor(): ?User
    {
        $user = $this->getUser();

        return $user instanceof User ? $user : null;
    }
}
