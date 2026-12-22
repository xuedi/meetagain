<?php declare(strict_types=1);

namespace App\Controller\Profile;

use App\Controller\AbstractController;
use App\DateFormat\Config as DateFormatConfig;
use App\DateFormat\Preference;
use App\Emails\Types\AccountDeletionEmail;
use App\Emails\Types\EventCommentDigestEmail;
use App\Emails\Types\EventReminderEmail;
use App\Emails\Types\NotificationMessageEmail;
use App\Emails\Types\RsvpAggregatedEmail;
use App\Entity\NotificationSettings;
use App\Entity\User;
use App\Form\AccountDeletionType;
use App\Form\ChangePassword;
use App\Form\DateStylesType;
use App\Security\OpenWhileRestricted;
use App\Security\Permission\Attribute\PermissionAttribute;
use App\Service\Config\LanguageService;
use App\Service\Config\LanguageTags;
use App\Service\Member\ActionException;
use App\Service\Member\ActionFailure;
use App\Service\Member\ConsentService;
use App\Service\Member\DataExport;
use App\Service\Member\DeletionFeedbackService;
use App\Service\Member\Erasure;
use App\Service\Member\PasswordResetService;
use App\Service\Member\ProfileService;
use App\Service\Member\UserService;
use App\Service\Notification\SettingsService;
use DateInterval;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Intl\Countries;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/profile/config')]
#[IsGranted('ROLE_USER')]
final class ConfigController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly ConsentService $consentService,
        private readonly SettingsService $notificationSettings,
        private readonly PasswordResetService $passwordService,
        private readonly TokenStorageInterface $tokenStorage,
        private readonly UserService $userService,
        private readonly DataExport $dataExport,
        private readonly AccountDeletionEmail $accountDeletionEmail,
        private readonly Security $security,
        private readonly DeletionFeedbackService $deletionFeedback,
        private readonly Preference $datePreference,
        private readonly LanguageService $languageService,
        private readonly LanguageTags $languageTags,
        private readonly ProfileService $profileService,
    ) {}

    #[Route('', name: 'app_profile_config', methods: ['GET'])]
    public function config(): Response
    {
        $this->denyAccessUnlessGranted(PermissionAttribute::USER_VIEW_SELF);

        return $this->render('profile/config/settings.html.twig', [
            'user' => $this->getAuthedUser(),
            'dateFormatForm' => $this->createDateFormatForm(),
            'helpParameters' => $this->helpParameters(),
        ]);
    }

    #[Route('/date-format', name: 'app_profile_config_date_format', methods: ['POST'])]
    #[OpenWhileRestricted]
    public function dateFormat(Request $request): Response
    {
        $this->denyAccessUnlessGranted(PermissionAttribute::USER_UPDATE_SELF);

        $form = $this->createDateFormatForm();
        $form->handleRequest($request);
        if (!$form->isSubmitted() || $this->failedCsrf($form)) {
            throw new BadRequestHttpException('Invalid CSRF token.');
        }
        if ($form->isValid()) {
            $choice = DateFormatConfig::fromFormData($form->getData());
            $user = $this->getAuthedUser();
            $user->setDateStyle($choice->dateStyle);
            $user->setTimeStyle($choice->timeStyle);
            $this->em->flush();
            $this->addFlash('success', 'profile_config.flash_date_format_saved');
        }

        return $this->redirectToRoute('app_profile_config');
    }

    #[Route('/languages', name: 'app_profile_config_languages', methods: ['GET', 'POST'])]
    #[OpenWhileRestricted]
    public function languages(Request $request): Response
    {
        $this->denyAccessUnlessGranted(PermissionAttribute::USER_VIEW_SELF);

        $user = $this->getAuthedUser();
        $flagCodes = $this->flagCodes();
        $form = $this->createLanguagesForm($user, $flagCodes, $request->getLocale());
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->denyAccessUnlessGranted(PermissionAttribute::USER_UPDATE_SELF);
            $flags = [];
            foreach ($flagCodes as $code) {
                $country = $form->get('flag_' . $code)->getData();
                $flags[$code] = is_string($country) && $country !== '' ? $country : null;
            }
            $this->profileService->changeLanguages($user, (string) $form->get('locale')->getData(), $flags);
            $this->addFlash('success', 'profile_config.flash_languages_saved');

            return $this->redirectToRoute('app_profile_config_languages');
        }

        return $this->render('profile/config/languages.html.twig', [
            'form' => $form,
            'flagCodes' => $flagCodes,
        ]);
    }

    #[Route('/password', name: 'app_profile_config_password', methods: ['GET', 'POST'])]
    #[OpenWhileRestricted]
    public function password(Request $request): Response
    {
        $this->denyAccessUnlessGranted(PermissionAttribute::USER_VIEW_SELF);

        $form = $this->createForm(ChangePassword::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->denyAccessUnlessGranted(PermissionAttribute::USER_PASSWORD_UPDATE);
            $user = $this->getAuthedUser();
            if (!$this->hasher->isPasswordValid($user, $form->get('oldPassword')->getData())) {
                $this->addFlash('error', 'profile_config.flash_password_old_invalid');

                return $this->redirectToRoute('app_profile_config_password');
            }
            $this->passwordService->changePassword($user, $form->get('newPassword')->getData());
            $this->tokenStorage->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
            $this->addFlash('success', 'profile_config.flash_password_changed');
            $this->addFlash('action', 'profile-password-success');

            return $this->redirectToRoute('app_profile_config_password');
        }

        return $this->render('profile/config/password.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/export', name: 'app_profile_config_export_page', methods: ['GET'])]
    public function exportPage(): Response
    {
        $this->denyAccessUnlessGranted(PermissionAttribute::USER_VIEW_SELF);

        return $this->render('profile/config/export.html.twig', [
            'user' => $this->getAuthedUser(),
        ]);
    }

    #[Route('/delete', name: 'app_profile_config_delete_page', methods: ['GET'])]
    public function deletePage(): Response
    {
        $this->denyAccessUnlessGranted(PermissionAttribute::USER_VIEW_SELF);

        return $this->renderDeletePage($this->createDeletionForm());
    }

    #[Route('/delete', name: 'app_profile_config_delete', methods: ['POST'])]
    #[OpenWhileRestricted]
    public function delete(Request $request): Response
    {
        $user = $this->getAuthedUser();
        $this->denyAccessUnlessGranted(PermissionAttribute::USER_UPDATE_SELF);

        $form = $this->createDeletionForm();
        $form->handleRequest($request);
        if (!$form->isSubmitted() || $this->failedCsrf($form)) {
            throw new BadRequestHttpException('Invalid CSRF token.');
        }
        if (!$form->isValid()) {
            return $this->renderDeletePage($form);
        }

        if (!$this->hasher->isPasswordValid($user, (string) $form->get('password')->getData())) {
            $this->addFlash('error', 'profile_config.flash_password_invalid');

            return $this->redirectToRoute('app_profile_config_delete_page');
        }

        try {
            $this->userService->requestOwnDeletion($user);
        } catch (ActionException $e) {
            $this->addFlash('error', $e->failure === ActionFailure::DeletionBlocked ? $e->getMessage() : 'profile_config.flash_delete_failed');

            return $this->redirectToRoute('app_profile_config_delete_page');
        }

        $this->deletionFeedback->record($form->get('reason')->getData(), $form->get('comment')->getData(), $request->getLocale());
        $this->accountDeletionEmail->send(['user' => $user]);
        $this->security->logout(false);
        $this->addFlash('success', 'profile_config.flash_deleted');
        $this->addFlash('action', 'profile-delete-success');

        return $this->redirectToRoute('app_login');
    }

    #[Route('/export', name: 'app_profile_config_export', methods: ['POST'])]
    #[OpenWhileRestricted]
    public function export(Request $request): Response
    {
        $user = $this->getAuthedUser();
        if (!$this->isCsrfTokenValid('app_profile_config_export' . $user->getId(), (string) $request->request->get('_token'))) {
            throw new BadRequestHttpException('Invalid CSRF token.');
        }
        $this->denyAccessUnlessGranted(PermissionAttribute::USER_VIEW_SELF);

        if (!$this->hasher->isPasswordValid($user, (string) $request->request->get('password'))) {
            $this->addFlash('error', 'profile_config.flash_password_invalid');

            return $this->redirectToRoute('app_profile_config_export_page');
        }

        $response = new BinaryFileResponse($this->dataExport->build($user));
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, 'my-data.zip');
        $response->headers->set('Content-Type', 'application/zip');
        $response->deleteFileAfterSend();

        return $response;
    }

    #[Route(
        '/toggle/{type}',
        name: 'app_profile_config_toggle',
        requirements: [
            'type' => 'osm|tagging|notification|public',
        ],
        methods: ['POST'],
    )]
    #[OpenWhileRestricted]
    public function toggle(Request $request, string $type): Response
    {
        if (!$this->isCsrfTokenValid('app_profile_config_toggle' . $type, (string) $request->request->get('_token'))) {
            throw new BadRequestHttpException('Invalid CSRF token.');
        }

        $this->denyAccessUnlessGranted(PermissionAttribute::USER_UPDATE_SELF);

        $user = $this->getAuthedUser();
        $newStatus = match ($type) {
            'osm' => $user->setOsmConsent(!$user->isOsmConsent())->isOsmConsent(),
            'tagging' => $user->setTagging(!$user->isTagging())->isTagging(),
            'notification' => $user->setNotification(!$user->isNotification())->isNotification(),
            'public' => $user->setPublic(!$user->isPublic())->isPublic(),
            default => throw new Exception("Invalid toggle type: {$type}"),
        };
        $this->em->persist($user);
        $this->em->flush();

        $response = $request->isXmlHttpRequest() ? new JsonResponse(['newStatus' => $newStatus]) : $this->redirectToRoute('app_profile_config');

        if ($type === 'osm') {
            $this->consentService->setShowOsm((bool) $newStatus, $response);
        }

        return $response;
    }

    #[Route('/toggleNotification/{type}', name: 'app_profile_config_toggle_notification', methods: ['POST'])]
    #[OpenWhileRestricted]
    public function toggleNotification(Request $request, string $type): Response
    {
        if (!$this->isCsrfTokenValid('app_profile_config_toggle_notification' . $type, (string) $request->request->get('_token'))) {
            throw new BadRequestHttpException('Invalid CSRF token.');
        }
        if (!NotificationSettings::isKnownKey($type)) {
            throw $this->createNotFoundException();
        }

        $user = $this->getAuthedUser();
        $newStatus = $this->notificationSettings->toggle($user, $type);

        if ($request->isXmlHttpRequest()) {
            return new JsonResponse(['newStatus' => $newStatus]);
        }

        return $this->redirectToRoute('app_profile_config');
    }

    #[Route('/info-panel', name: 'app_profile_config_info_panel', methods: ['POST'])]
    #[OpenWhileRestricted]
    public function infoPanel(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('info_panel', (string) $request->request->get('_token'))) {
            throw new BadRequestHttpException('Invalid CSRF token.');
        }
        $this->denyAccessUnlessGranted(PermissionAttribute::USER_UPDATE_SELF);

        $key = (string) $request->request->get('key');
        if (preg_match(User::INFO_PANEL_KEY_PATTERN, $key) !== 1) {
            throw new BadRequestHttpException('Invalid info panel key.');
        }
        $this->getAuthedUser()->setInfoPanelHidden($key, $request->request->getBoolean('hidden'));
        $this->em->flush();

        return $request->isXmlHttpRequest() ? new Response(null, Response::HTTP_NO_CONTENT) : $this->redirectBack($request);
    }

    #[Route('/info-panel/reset', name: 'app_profile_config_info_panel_reset', methods: ['POST'])]
    #[OpenWhileRestricted]
    public function resetInfoPanels(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('info_panel_reset', (string) $request->request->get('_token'))) {
            throw new BadRequestHttpException('Invalid CSRF token.');
        }
        $this->denyAccessUnlessGranted(PermissionAttribute::USER_UPDATE_SELF);

        $this->getAuthedUser()->clearHiddenInfoPanels();
        $this->em->flush();
        $this->addFlash('success', 'profile_config.flash_info_panels_reset');

        return $this->redirectToRoute('app_profile_config');
    }

    private function redirectBack(Request $request): Response
    {
        $referer = (string) $request->headers->get('referer');
        if ($referer !== '' && parse_url($referer, PHP_URL_HOST) === $request->getHost()) {
            return $this->redirect($referer);
        }

        return $this->redirectToRoute('app_profile_config');
    }

    private function createDeletionForm(): FormInterface
    {
        return $this->createForm(AccountDeletionType::class, null, [
            'action' => $this->generateUrl('app_profile_config_delete'),
            'erasure_window_days' => Erasure::ERASURE_WINDOW_DAYS,
        ]);
    }

    private function renderDeletePage(FormInterface $form): Response
    {
        $user = $this->getAuthedUser();

        return $this->render('profile/config/delete.html.twig', [
            'user' => $user,
            'form' => $form,
            'deletionBlocker' => $this->userService->findDeletionBlocker($user),
            'erasureWindowDays' => Erasure::ERASURE_WINDOW_DAYS,
        ]);
    }

    private function failedCsrf(FormInterface $form): bool
    {
        foreach ($form->getErrors() as $error) {
            if ($error instanceof FormError && $error->getCause() instanceof CsrfToken) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, int> */
    private function helpParameters(): array
    {
        return [
            '%message_hours%' => new DateInterval(NotificationMessageEmail::DELAY)->h,
            '%reminder_hours%' => new DateInterval(EventReminderEmail::WINDOW)->h,
            '%follower_hours%' => new DateInterval(RsvpAggregatedEmail::WINDOW)->h,
            '%comment_minutes%' => new DateInterval(EventCommentDigestEmail::DELAY)->i,
        ];
    }

    private function createDateFormatForm(): FormInterface
    {
        $user = $this->getAuthedUser();

        return $this->createForm(DateStylesType::class, null, [
            'action' => $this->generateUrl('app_profile_config_date_format'),
            'record' => new DateFormatConfig($user->getDateStyle(), $user->getTimeStyle()),
            'inherited' => $this->datePreference->currentDefault(),
            'date_label' => 'profile_config.field_date_style',
            'time_label' => 'profile_config.field_time_style',
            'default_label' => 'profile_config.choice_date_format_default',
        ]);
    }

    /**
     * @return list<string>
     */
    private function flagCodes(): array
    {
        $codes = $this->languageService->getFilteredEnabledCodes();

        return array_values(array_filter($codes, fn(string $code): bool => $this->languageTags->flagCountries($code) !== []));
    }

    /**
     * @param list<string> $flagCodes
     */
    private function createLanguagesForm(User $user, array $flagCodes, string $displayLocale): FormInterface
    {
        $languages = [];
        foreach ($this->languageService->getFilteredEnabledCodes() as $code) {
            $languages['language_' . $code] = $code;
        }

        $builder = $this->createFormBuilder()->add('locale', ChoiceType::class, [
            'label' => 'profile_config.field_language',
            'choices' => $languages,
            'data' => in_array($user->getLocale(), $languages, true) ? $user->getLocale() : $displayLocale,
        ]);

        $intlLocale = $this->languageTags->intlLocale($displayLocale);
        foreach ($flagCodes as $code) {
            $choices = ['profile_config.choice_flag_badge' => ''];
            foreach ($this->languageTags->flagCountries($code) as $country) {
                $choices[Countries::getName(strtoupper($country), $intlLocale)] = $country;
            }
            $builder->add('flag_' . $code, ChoiceType::class, [
                'label' => false,
                'choices' => $choices,
                'expanded' => true,
                'required' => false,
                'placeholder' => false,
                'data' => $user->getLanguageFlag($code) ?? '',
                'choice_translation_domain' => false,
            ]);
        }

        return $builder->getForm();
    }
}
