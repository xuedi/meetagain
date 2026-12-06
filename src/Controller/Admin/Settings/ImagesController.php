<?php declare(strict_types=1);

namespace App\Controller\Admin\Settings;

use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\Actions\AdminTopActionButton;
use App\Admin\Top\Actions\AdminTopActionDropdown;
use App\Admin\Top\Actions\AdminTopActionDropdownOption;
use App\Admin\Top\Actions\AdminTopActionForm;
use App\Admin\Top\AdminTop;
use App\Admin\Top\Infos\AdminTopInfoHtml;
use App\Entity\Image;
use App\Enum\AttributionStatus;
use App\Enum\ImageIssueFilter;
use App\Enum\ImageType;
use App\Service\Config\LanguageService;
use App\Service\Media\AltLocaleRequirementResolver;
use App\Service\Media\ImageAltService;
use App\Service\Media\ImageAltStatusCache;
use App\Service\Media\ImageAttributionService;
use App\Service\Media\ImageLocationService;
use App\Service\Media\ImageService;
use App\Service\Media\ImageTypes\ImageTypeRegistry;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/system/images')]
#[IsGranted('ROLE_ADMIN')]
final class ImagesController extends AbstractSettingsController implements AdminNavigationInterface, AdminTabsInterface
{
    private const string DEFAULT_RANGE = 'all';

    /** @var array<string, string|null> */
    private const array RANGE_OFFSETS = [
        '24h' => '-24 hours',
        '1w' => '-1 week',
        '1m' => '-1 month',
        '1y' => '-1 year',
        'all' => null,
    ];

    public function __construct(
        TranslatorInterface $translator,
        private readonly ImageService $imageService,
        private readonly ImageLocationService $imageLocationService,
        private readonly ImageTypeRegistry $imageTypeRegistry,
        private readonly EntityManagerInterface $entityManager,
        private readonly LanguageService $languageService,
        private readonly AltLocaleRequirementResolver $altLocaleRequirementResolver,
        private readonly ImageAltService $imageAltService,
        private readonly ImageAltStatusCache $imageAltStatusCache,
        private readonly ImageAttributionService $attributionService,
    ) {
        parent::__construct($translator, 'images');
    }

    #[Route('', name: 'app_admin_system_images', methods: ['GET'])]
    public function images(Request $request): Response
    {
        $range = $request->query->getString('range', self::DEFAULT_RANGE);
        if (!array_key_exists($range, self::RANGE_OFFSETS)) {
            $range = self::DEFAULT_RANGE;
        }
        $rangeOffset = self::RANGE_OFFSETS[$range];
        $since = $rangeOffset !== null ? new DateTimeImmutable($rangeOffset) : null;

        $locationParam = $request->query->getString('location');
        $locationFilter = $this->resolveLocation($locationParam);
        $issuesFilter = ImageIssueFilter::tryFrom($request->query->getString('issues')) ?? ImageIssueFilter::All;

        $totalCount = $this->imageService->countFiltered(null, null);
        $images = $this->imageService->findFiltered($locationFilter, $since);
        $usageCounts = $this->imageLocationService->countPerImageId();

        $issuesByImageId = $this->classifyIssues($images);
        $issueCounts = $this->countIssues($issuesByImageId);
        if ($issuesFilter !== ImageIssueFilter::All) {
            $matchingImages = [];
            foreach ($images as $image) {
                $issues = $issuesByImageId[(int) $image->getId()];
                $matches = $issuesFilter === ImageIssueFilter::Healthy ? $issues === [] : in_array($issuesFilter, $issues, true);
                if ($matches) {
                    $matchingImages[] = $image;
                }
            }
            $images = $matchingImages;
        }

        $info = [
            new AdminTopInfoHtml(sprintf('<strong>%d</strong>&nbsp;%s', $totalCount, $this->translator->trans('admin_system_images.summary_total'))),
        ];
        if ($since !== null || $locationFilter !== null || $issuesFilter !== ImageIssueFilter::All) {
            $info[] = new AdminTopInfoHtml(sprintf(
                '<strong>%d</strong>&nbsp;%s',
                count($images),
                $this->translator->trans('admin_system_images.summary_in_range'),
            ));
        }

        $adminTop = new AdminTop(info: $info, actions: [
            new AdminTopActionForm(
                label: $this->translator->trans('admin_system_images.button_sync'),
                target: $this->generateUrl('app_admin_system_images_sync'),
                csrfTokenId: 'admin_system_images_sync',
                icon: 'sync',
                variant: 'is-warning',
            ),
            $this->buildIssuesDropdown($issuesFilter, $locationFilter, $range, $issueCounts),
            $this->buildLocationDropdown($locationFilter, $range, $since, $issuesFilter),
            $this->buildRangeDropdown($range, $locationFilter, $issuesFilter),
        ]);

        return $this->render('admin/system/images/index.html.twig', [
            'active' => 'system',
            'images' => $images,
            'usageCounts' => $usageCounts,
            'imageIssues' => $this->translateIssues($issuesByImageId),
            'adminTop' => $adminTop,
            'adminTabs' => $this->getTabs(),
        ]);
    }

    #[Route('/{id}', name: 'app_admin_system_images_show', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function show(int $id): Response
    {
        $image = $this->imageService->findImage($id);
        if ($image === null) {
            throw $this->createNotFoundException('Image not found');
        }

        $locations = $this->imageLocationService->findByImageId($id);

        $editLinks = [];
        foreach ($locations as $location) {
            $editLinks[$location->getId()] = $this->imageLocationService->resolveEditLink($location);
        }

        $typeName = htmlspecialchars($image->getType()->name, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $adminTop = new AdminTop(info: [
            new AdminTopInfoHtml(sprintf('<strong>#%d</strong>', $image->getId())),
            new AdminTopInfoHtml(sprintf('<span class="tag is-light">%s</span>', $typeName)),
        ], actions: [
            new AdminTopActionButton(
                label: $this->translator->trans('global.button_back'),
                target: $this->generateUrl('app_admin_system_images'),
                icon: 'arrow-left',
            ),
        ]);

        return $this->render('admin/system/images/show.html.twig', [
            'active' => 'system',
            'image' => $image,
            'locations' => $locations,
            'editLinks' => $editLinks,
            'previewSize' => $this->imageTypeRegistry->getAdminPreviewSize($image->getType()),
            'sourceLocale' => $this->languageService->getFilteredDefaultLocale(),
            'adminTop' => $adminTop,
            'adminTabs' => $this->getTabs(),
        ]);
    }

    #[Route('/{id}/alt', name: 'app_admin_system_images_update_alt', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function updateAlt(int $id, Request $request): Response
    {
        $image = $this->imageService->findImage($id);
        if ($image === null) {
            throw $this->createNotFoundException('Image not found');
        }

        if (!$this->isCsrfTokenValid('image_update_alt_' . $id, (string) $request->request->get('_token'))) {
            return $this->redirectToRoute('app_admin_system_images_show', ['id' => $id]);
        }

        $locale = (string) $request->request->get('locale', '');
        if (!in_array($locale, $this->altLocaleRequirementResolver->getRequiredAltLocales($image), true)) {
            return $this->redirectToRoute('app_admin_system_images_show', ['id' => $id]);
        }

        $this->imageAltService->applyAlt($image, [$locale => (string) $request->request->get('alt', '')]);

        $this->addFlash('success', $this->translator->trans('admin_system_images.flash_alt_saved'));

        return $this->redirectToRoute('app_admin_system_images_show', ['id' => $id]);
    }

    #[Route('/{id}/attribution', name: 'app_admin_system_images_update_attribution', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function updateAttribution(int $id, Request $request): Response
    {
        $image = $this->imageService->findImage($id);
        if ($image === null) {
            throw $this->createNotFoundException('Image not found');
        }

        if (!$this->isCsrfTokenValid('image_update_attribution_' . $id, (string) $request->request->get('_token'))) {
            return $this->redirectToRoute('app_admin_system_images_show', ['id' => $id]);
        }

        $attribution = trim((string) $request->request->get('attribution', ''));
        $attribution = mb_substr($attribution, 0, 500);

        $image->setAttribution($attribution === '' ? null : $attribution);
        $image->setAttributionNotRequired($request->request->getBoolean('attribution_not_required'));
        $image->setUpdatedAt(new DateTimeImmutable());
        $this->entityManager->flush();
        $this->attributionService->invalidate();

        $this->addFlash('success', $this->translator->trans('admin_system_images.flash_attribution_saved'));

        return $this->redirectToRoute('app_admin_system_images_show', ['id' => $id]);
    }

    #[Route('/sync', name: 'app_admin_system_images_sync', methods: ['POST'])]
    public function sync(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('admin_system_images_sync', (string) $request->request->get('_token'))) {
            throw new BadRequestHttpException('Invalid CSRF token.');
        }

        $startTime = microtime(true);

        $this->imageLocationService->discover();
        $this->imageAltStatusCache->warm($this->imageService->findFiltered(null, null));
        $deleted = $this->imageService->deleteObsoleteThumbnails();
        $created = $this->imageService->regenerateAllThumbnails();

        $executionTime = round(microtime(true) - $startTime, 2);

        $this->addFlash('success', $this->translator->trans('admin_system_images.flash_synced', [
            '%deleted%' => $deleted,
            '%created%' => $created,
            '%seconds%' => $executionTime,
        ]));

        return $this->redirectToRoute('app_admin_system_images');
    }

    /**
     * @param list<Image> $images
     * @return array<int, list<ImageIssueFilter>>
     */
    private function classifyIssues(array $images): array
    {
        $missingAltMap = $this->imageAltStatusCache->getMissingAltMap($images);

        $issuesByImageId = [];
        foreach ($images as $image) {
            $issues = [];
            if ($missingAltMap[(int) $image->getId()] ?? false) {
                $issues[] = ImageIssueFilter::MissingAlt;
            }
            if ($image->getAttributionStatus() === AttributionStatus::Pending) {
                $issues[] = ImageIssueFilter::MissingAttribution;
            }
            if ($image->getReported() !== null) {
                $issues[] = ImageIssueFilter::Reported;
            }
            $issuesByImageId[(int) $image->getId()] = $issues;
        }

        return $issuesByImageId;
    }

    /**
     * @param array<int, list<ImageIssueFilter>> $issuesByImageId
     * @return array<string, int> filter value => image count
     */
    private function countIssues(array $issuesByImageId): array
    {
        $filterValues = array_map(static fn(ImageIssueFilter $case): string => $case->value, ImageIssueFilter::cases());
        $counts = array_fill_keys($filterValues, 0);
        foreach ($issuesByImageId as $issues) {
            if ($issues === []) {
                ++$counts[ImageIssueFilter::Healthy->value];
            }
            foreach ($issues as $issue) {
                ++$counts[$issue->value];
            }
        }

        return $counts;
    }

    /**
     * @param array<int, list<ImageIssueFilter>> $issuesByImageId
     * @return array<int, list<string>> imageId => translated issue labels
     */
    private function translateIssues(array $issuesByImageId): array
    {
        $labelsByImageId = [];
        foreach ($issuesByImageId as $imageId => $issues) {
            $labelsByImageId[$imageId] = array_map(fn(ImageIssueFilter $issue): string => $this->translator->trans($issue->label()), $issues);
        }

        return $labelsByImageId;
    }

    private function resolveLocation(string $param): ?ImageType
    {
        if ($param === '') {
            return null;
        }

        foreach (ImageType::cases() as $case) {
            if ($case->name === $param) {
                return $case;
            }
        }

        return null;
    }

    /**
     * @param array<string, int> $counts filter value => image count
     */
    private function buildIssuesDropdown(ImageIssueFilter $current, ?ImageType $location, string $range, array $counts): AdminTopActionDropdown
    {
        $extraParams = [];
        if ($location !== null) {
            $extraParams['location'] = $location->name;
        }
        if ($range !== self::DEFAULT_RANGE) {
            $extraParams['range'] = $range;
        }

        $options = [];
        foreach (ImageIssueFilter::cases() as $case) {
            $params = $case === ImageIssueFilter::All ? $extraParams : ['issues' => $case->value] + $extraParams;
            $options[] = new AdminTopActionDropdownOption(
                label: $this->translator->trans($case->label()),
                target: $this->generateUrl('app_admin_system_images', $params),
                isActive: $case === $current,
                count: $case === ImageIssueFilter::All ? null : $counts[$case->value],
            );
        }

        $filterLabel = $this->translator->trans('admin_system_images.issues_filter_label');
        $currentLabel = $this->translator->trans($current->label());

        return new AdminTopActionDropdown(label: sprintf('%s %s', $filterLabel, $currentLabel), options: $options, icon: 'triangle-exclamation');
    }

    private function buildLocationDropdown(?ImageType $current, string $range, ?DateTimeImmutable $since, ImageIssueFilter $issues): AdminTopActionDropdown
    {
        $extraParams = $range === self::DEFAULT_RANGE ? [] : ['range' => $range];
        if ($issues !== ImageIssueFilter::All) {
            $extraParams['issues'] = $issues->value;
        }

        $options = [
            new AdminTopActionDropdownOption(
                label: $this->translator->trans('admin_system_images.location_filter_all'),
                target: $this->generateUrl('app_admin_system_images', $extraParams),
                isActive: $current === null,
            ),
        ];
        foreach (ImageType::cases() as $case) {
            $params = ['location' => $case->name] + $extraParams;
            $options[] = new AdminTopActionDropdownOption(
                label: $case->name,
                target: $this->generateUrl('app_admin_system_images', $params),
                isActive: $current === $case,
                count: $this->imageService->countFiltered($case, $since),
            );
        }

        $filterLabel = $this->translator->trans('admin_system_images.location_filter_label');
        $currentLabel = $current === null ? $this->translator->trans('admin_system_images.location_filter_all') : $current->name;

        return new AdminTopActionDropdown(label: sprintf('%s %s', $filterLabel, $currentLabel), options: $options, icon: 'map-pin');
    }

    private function buildRangeDropdown(string $current, ?ImageType $location, ImageIssueFilter $issues): AdminTopActionDropdown
    {
        $options = [];
        foreach (self::RANGE_OFFSETS as $key => $offset) {
            $params = $key === self::DEFAULT_RANGE ? [] : ['range' => $key];
            if ($location !== null) {
                $params['location'] = $location->name;
            }
            if ($issues !== ImageIssueFilter::All) {
                $params['issues'] = $issues->value;
            }
            $optionSince = $offset !== null ? new DateTimeImmutable($offset) : null;
            $options[] = new AdminTopActionDropdownOption(
                label: $this->translator->trans('admin_system_images.range_' . $key),
                target: $this->generateUrl('app_admin_system_images', $params),
                isActive: $key === $current,
                count: $key === self::DEFAULT_RANGE ? null : $this->imageService->countFiltered($location, $optionSince),
            );
        }

        return new AdminTopActionDropdown(
            label: sprintf(
                '%s %s',
                $this->translator->trans('admin_system_images.range_filter_label'),
                $this->translator->trans('admin_system_images.range_' . $current),
            ),
            options: $options,
            icon: 'clock',
        );
    }
}
