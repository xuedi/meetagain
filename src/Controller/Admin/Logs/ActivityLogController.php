<?php declare(strict_types=1);

namespace App\Controller\Admin\Logs;

use App\Activity\ActivityService;
use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\Actions\AdminTopActionButton;
use App\Admin\Top\Actions\AdminTopActionDropdown;
use App\Admin\Top\Actions\AdminTopActionDropdownOption;
use App\Admin\Top\AdminTop;
use App\Admin\Top\Infos\AdminTopInfoHtml;
use App\Service\Member\UserService;
use DateTimeImmutable;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/logs')]
#[IsGranted('ROLE_ADMIN')]
final class ActivityLogController extends AbstractLogsController implements AdminNavigationInterface, AdminTabsInterface
{
    private const string DEFAULT_RANGE = '24h';
    private const int PAGE_SIZE = 100;

    /** @var array<string, string|null> */
    private const array RANGE_OFFSETS = [
        '1h' => '-1 hour',
        '24h' => '-24 hours',
        '1w' => '-1 week',
        '1m' => '-1 month',
        'all' => null,
    ];

    public function __construct(
        TranslatorInterface $translator,
        private readonly ActivityService $activityService,
        private readonly UserService $userService,
    ) {
        parent::__construct($translator, 'activity');
    }

    #[Route('', name: 'app_admin_logs')]
    public function index(): Response
    {
        return $this->redirectToRoute('app_admin_activity_log');
    }

    #[Route('/activity', name: 'app_admin_activity_log')]
    public function list(Request $request): Response
    {
        $range = $request->query->getString('range', self::DEFAULT_RANGE);
        if (!array_key_exists($range, self::RANGE_OFFSETS)) {
            $range = self::DEFAULT_RANGE;
        }
        $sinceByRange = $this->sinceByRange();
        $since = $sinceByRange[$range];

        $userFilterId = $request->query->getInt('user') ?: null;
        $userFilter = $userFilterId !== null ? $this->userService->findUser($userFilterId) : null;
        $resolvedUserId = $userFilter?->getId();

        $type = $request->query->getString('type') ?: null;

        $counts = $this->activityService->countByRange($sinceByRange, $resolvedUserId, $type);
        $rangeCount = $counts['ranges'][$range];
        $pageTotal = max(1, (int) ceil($rangeCount / self::PAGE_SIZE));
        $page = min(max(1, $request->query->getInt('page', 1)), $pageTotal);
        $activities = $this->activityService->getAdminList(self::PAGE_SIZE, ($page - 1) * self::PAGE_SIZE, $since, $resolvedUserId, $type);

        $actions = [
            $this->buildTypeDropdown($type, $range, $resolvedUserId, $this->activityService->countByType($since, $resolvedUserId)),
            $this->buildRangeDropdown($range, $resolvedUserId, $type, $counts['ranges']),
        ];
        if ($userFilter !== null) {
            $actions[] = new AdminTopActionButton(
                label: $this->translator->trans('admin_logs.remove_user_filter', [
                    '%email%' => (string) $userFilter->getEmail(),
                ]),
                target: $this->generateUrl('app_admin_activity_log', $this->filterParams($range, null, $type)),
                icon: 'xmark',
            );
        }

        $adminTop = new AdminTop(
            info: $this->buildInfo($counts['total'], $rangeCount, $since !== null || $userFilter !== null || $type !== null),
            actions: $actions,
        );

        return $this->render('admin/logs/logs_activity_list.html.twig', [
            'active' => 'logs',
            'activeLog' => 'activity',
            'activities' => $activities,
            'filterParams' => $this->filterParams($range, null, $type),
            'userFilterId' => $resolvedUserId,
            'pageCurrent' => $page,
            'pageTotal' => $pageTotal,
            'pageParams' => $this->filterParams($range, $resolvedUserId, $type),
            'adminTop' => $adminTop,
            'adminTabs' => $this->getTabs(),
        ]);
    }

    #[Route('/activity/{id}', name: 'app_admin_activity_log_show')]
    public function show(int $id): Response
    {
        $activity = $this->activityService->getAdminDetail($id);
        if ($activity === null) {
            throw $this->createNotFoundException();
        }

        $createdAt = $activity->getCreatedAt()->format('Y-m-d H:i:s');
        $type = htmlspecialchars($activity->getType() ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $adminTop = new AdminTop(info: [
            new AdminTopInfoHtml(sprintf('<strong>%s</strong>', $createdAt)),
            new AdminTopInfoHtml(sprintf('<span class="tag is-light is-medium">%s</span>', $type)),
        ], actions: [
            new AdminTopActionButton(
                label: $this->translator->trans('admin_logs.back'),
                target: $this->generateUrl('app_admin_activity_log'),
                icon: 'arrow-left',
            ),
        ]);

        return $this->render('admin/logs/logs_activity_show.html.twig', [
            'active' => 'logs',
            'activeLog' => 'activity',
            'activity' => $activity,
            'adminTop' => $adminTop,
            'adminTabs' => $this->getTabs(),
        ]);
    }

    /**
     * @return list<AdminTopInfoHtml>
     */
    private function buildInfo(int $totalCount, int $rangeCount, bool $isFiltered): array
    {
        $info = [
            new AdminTopInfoHtml(sprintf('<strong>%d</strong>&nbsp;%s', $totalCount, $this->translator->trans('admin_logs.summary_total_activities'))),
        ];

        if ($isFiltered) {
            $info[] = new AdminTopInfoHtml(sprintf('<strong>%d</strong>&nbsp;%s', $rangeCount, $this->translator->trans('admin_logs.summary_in_range')));
        }

        return $info;
    }

    /**
     * @param array<string, int> $rangeCounts
     */
    private function buildRangeDropdown(string $current, ?int $userId, ?string $type, array $rangeCounts): AdminTopActionDropdown
    {
        $options = [];
        foreach (array_keys(self::RANGE_OFFSETS) as $key) {
            $options[] = new AdminTopActionDropdownOption(
                label: $this->translator->trans('admin_logs.range_' . $key),
                target: $this->generateUrl('app_admin_activity_log', $this->filterParams($key, $userId, $type)),
                isActive: $key === $current,
                count: $rangeCounts[$key],
            );
        }

        return new AdminTopActionDropdown(
            label: sprintf('%s %s', $this->translator->trans('admin_logs.range_label'), $this->translator->trans('admin_logs.range_' . $current)),
            options: $options,
            icon: 'clock',
        );
    }

    /**
     * @param array<string, int> $typeCounts
     */
    private function buildTypeDropdown(?string $current, string $range, ?int $userId, array $typeCounts): AdminTopActionDropdown
    {
        $allLabel = $this->translator->trans('admin_logs.type_filter_all');
        if ($current !== null) {
            $typeCounts += [$current => 0];
            ksort($typeCounts);
        }

        $options = [
            new AdminTopActionDropdownOption(
                label: $allLabel,
                target: $this->generateUrl('app_admin_activity_log', $this->filterParams($range, $userId, null)),
                isActive: $current === null,
            ),
        ];
        foreach ($typeCounts as $type => $count) {
            $options[] = new AdminTopActionDropdownOption(
                label: $type,
                target: $this->generateUrl('app_admin_activity_log', $this->filterParams($range, $userId, $type)),
                isActive: $type === $current,
                count: $count,
            );
        }

        return new AdminTopActionDropdown(
            label: sprintf('%s %s', $this->translator->trans('admin_logs.type_filter_label'), $current ?? $allLabel),
            options: $options,
            icon: 'filter',
        );
    }

    /**
     * @return array<string, DateTimeImmutable|null>
     */
    private function sinceByRange(): array
    {
        return array_map(static fn(?string $offset): ?DateTimeImmutable => $offset !== null ? new DateTimeImmutable($offset) : null, self::RANGE_OFFSETS);
    }

    /**
     * @return array<string, int|string>
     */
    private function filterParams(string $range, ?int $userId, ?string $type): array
    {
        return array_filter([
            'range' => $range === self::DEFAULT_RANGE ? null : $range,
            'user' => $userId,
            'type' => $type,
        ]);
    }
}
