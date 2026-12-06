<?php declare(strict_types=1);

namespace App\Controller\Admin\Settings;

use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\Actions\AdminTopActionButton;
use App\Admin\Top\AdminTop;
use App\Admin\Top\Infos\AdminTopInfoText;
use App\DateFormat\Config as DateFormatConfig;
use App\DateFormat\Preference;
use App\Entity\Image;
use App\Entity\User;
use App\Enum\ImageType;
use App\Form\DateStylesType;
use App\Form\SettingsType;
use App\Form\WebsiteImageType;
use App\Security\Permission\Attribute\PermissionAttribute;
use App\Service\Cms\CmsService;
use App\Service\Config\ConfigService;
use App\Service\Config\LanguageService;
use App\Service\Media\ImageLocationService;
use App\Service\Media\ImageService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AuthenticationCredentialsNotFoundException;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/system')]
#[IsGranted('ROLE_ADMIN')]
final class ConfigController extends AbstractSettingsController implements AdminNavigationInterface, AdminTabsInterface
{
    public function __construct(
        TranslatorInterface $translator,
        private readonly ConfigService $configService,
        private readonly ImageService $imageService,
        private readonly ImageLocationService $imageLocationService,
        private readonly EntityManagerInterface $entityManager,
        private readonly CmsService $cmsService,
        private readonly LanguageService $languageService,
        private readonly Preference $datePreference,
    ) {
        parent::__construct($translator, 'config');
    }

    #[Route('', name: 'app_admin_system')]
    public function index(): Response
    {
        return $this->redirectToRoute('app_admin_system_config');
    }

    #[Route('/config', name: 'app_admin_system_config', methods: ['GET', 'POST'])]
    public function config(Request $request): Response
    {
        $this->denyAccessUnlessGranted(PermissionAttribute::SYSTEM_SETTINGS_READ);

        $form = $this->createForm(SettingsType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->denyAccessUnlessGranted(PermissionAttribute::SYSTEM_SETTINGS_UPDATE);
            $this->configService->saveForm($form->getData());
            $this->addFlash('success', $this->translator->trans('admin_system_config.flash_saved'));
        }

        $dateFormatForm = $this->createForm(DateStylesType::class, null, ['record' => $this->datePreference->record(null)]);
        $dateFormatForm->handleRequest($request);

        if ($dateFormatForm->isSubmitted() && $dateFormatForm->isValid()) {
            $this->denyAccessUnlessGranted(PermissionAttribute::SYSTEM_SETTINGS_UPDATE);
            $this->datePreference->save(DateFormatConfig::fromFormData($dateFormatForm->getData()), null);
            $this->addFlash('success', $this->translator->trans('admin_system_config.flash_saved'));

            return $this->redirectToRoute('app_admin_system_config');
        }

        $websiteImageForm = $this->createForm(WebsiteImageType::class);
        $websiteImageForm->handleRequest($request);

        if ($websiteImageForm->isSubmitted() && $websiteImageForm->isValid()) {
            $file = $websiteImageForm->get('file')->getData();
            if ($file instanceof UploadedFile) {
                $oldId = $this->configService->getWebsiteImageId();
                $image = $this->imageService->upload($file, $this->requireUser(), ImageType::WebsiteImage);
                if ($image instanceof Image) {
                    $this->entityManager->flush();
                    $this->imageService->createThumbnails($image, ImageType::WebsiteImage);
                    $this->configService->setWebsiteImageId($image->getId());
                    if ($oldId !== null) {
                        $this->imageLocationService->removeLocation($oldId, ImageType::WebsiteImage, 0);
                    }
                    $this->imageLocationService->addLocation($image->getId(), ImageType::WebsiteImage, 0);
                    $this->cmsService->invalidateAll();
                    $this->addFlash('success', $this->translator->trans('admin_system_config.flash_website_image_saved'));
                }
            }
        }

        $currentWebsiteImage = null;
        $currentWebsiteImageId = $this->configService->getWebsiteImageId();
        if ($currentWebsiteImageId !== null) {
            $currentWebsiteImage = $this->imageService->findImage($currentWebsiteImageId);
        }

        $adminTop = new AdminTop(info: [new AdminTopInfoText($this->translator->trans('admin_system_config.intro'))], actions: [
            new AdminTopActionButton(
                label: $this->translator->trans('admin_system_config.button_security'),
                target: $this->generateUrl('app_admin_system_security'),
                icon: 'shield-halved',
            ),
            new AdminTopActionButton(
                label: $this->translator->trans('admin_system_config.button_view_redis_cache'),
                target: $this->generateUrl('app_admin_system_redis_cache'),
                icon: 'database',
            ),
        ]);

        return $this->render('admin/system/config/index.html.twig', [
            'active' => 'system',
            'form' => $form,
            'dateFormatForm' => $dateFormatForm,
            'websiteImageForm' => $websiteImageForm,
            'currentWebsiteImage' => $currentWebsiteImage,
            'config' => $this->configService->getBooleanConfigs(),
            'footerLocales' => $this->languageService->getEnabledCodes(),
            'footerColumns' => array_keys(ConfigService::FOOTER_COLUMN_DEFAULTS),
            'adminTop' => $adminTop,
            'adminTabs' => $this->getTabs(),
        ]);
    }

    #[Route('/boolean/{name}', name: 'app_admin_system_boolean', methods: ['POST'])]
    public function boolean(Request $request, string $name): Response
    {
        $this->denyAccessUnlessGranted(PermissionAttribute::SYSTEM_SETTINGS_UPDATE);

        if (!$this->isCsrfTokenValid('app_admin_system_boolean' . $name, (string) $request->request->get('_token'))) {
            throw new BadRequestHttpException('Invalid CSRF token.');
        }

        $value = $this->configService->toggleBoolean($name);

        if ($request->isXmlHttpRequest()) {
            return new JsonResponse(['newStatus' => $value]);
        }

        return $this->redirectToRoute('app_admin_system_config');
    }

    private function requireUser(): User
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw new AuthenticationCredentialsNotFoundException();
        }

        return $user;
    }
}
