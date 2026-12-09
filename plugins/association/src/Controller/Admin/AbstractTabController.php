<?php declare(strict_types=1);

namespace Plugin\Association\Controller\Admin;

use App\Admin\Navigation\AdminLink;
use App\Admin\Navigation\AdminNavigationConfig;
use App\Admin\Tabs\AdminTab;
use App\Admin\Tabs\AdminTabs;
use Plugin\Association\Security\RegisterChecker;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatorInterface;

abstract class AbstractTabController extends AbstractController
{
    public const string GROUP_REGISTER = 'association_register';
    public const string GROUP_ASSEMBLIES = 'association_assemblies';
    public const string GROUP_ORGANIZATION = 'association_organization';
    public const string GROUP_FINANCES = 'association_finances';
    public const string GROUP_BOOKS = 'association_books';

    private const array GROUPS = [
        'register' => self::GROUP_REGISTER,
        'offices' => self::GROUP_REGISTER,
        'types' => self::GROUP_REGISTER,
        'assemblies' => self::GROUP_ASSEMBLIES,
        'board' => self::GROUP_ASSEMBLIES,
        'motions' => self::GROUP_ASSEMBLIES,
        'demands' => self::GROUP_ASSEMBLIES,
        'resolutions' => self::GROUP_ASSEMBLIES,
        'bulletins' => self::GROUP_ASSEMBLIES,
        'organization' => self::GROUP_ORGANIZATION,
        'bylaws' => self::GROUP_ORGANIZATION,
        'privacy' => self::GROUP_ORGANIZATION,
        'finances' => self::GROUP_ORGANIZATION,
        'dues' => self::GROUP_FINANCES,
        'charges' => self::GROUP_FINANCES,
        'mandates' => self::GROUP_FINANCES,
        'collections' => self::GROUP_FINANCES,
        'bank' => self::GROUP_FINANCES,
        'dunning' => self::GROUP_FINANCES,
        'donations' => self::GROUP_FINANCES,
        'receipts' => self::GROUP_FINANCES,
        'books' => self::GROUP_BOOKS,
        'accounts' => self::GROUP_BOOKS,
        'closings' => self::GROUP_BOOKS,
        'reports' => self::GROUP_BOOKS,
        'allowances' => self::GROUP_BOOKS,
        'exports' => self::GROUP_BOOKS,
        'timely_use' => self::GROUP_BOOKS,
        'retention' => self::GROUP_BOOKS,
        'legal_values' => self::GROUP_ORGANIZATION,
    ];

    private const array FINANCE_TABS = [
        'finances',
        'dues',
        'charges',
        'mandates',
        'collections',
        'bank',
        'dunning',
        'donations',
        'receipts',
        'books',
        'accounts',
        'closings',
        'reports',
        'allowances',
        'exports',
        'timely_use',
        'retention',
    ];

    public function __construct(
        protected readonly TranslatorInterface $translator,
        private readonly string $activeTab,
    ) {}

    public function getAdminNavigation(): ?AdminNavigationConfig
    {
        return new AdminNavigationConfig(
            section: 'association_admin.section',
            links: [
                new AdminLink(
                    label: 'association_admin.menu_register',
                    route: 'app_admin_association_register',
                    active: self::GROUP_REGISTER,
                    role: RegisterChecker::READ_ATTRIBUTE,
                ),
                new AdminLink(
                    label: 'association_admin.menu_assemblies',
                    route: 'app_admin_association_assemblies',
                    active: self::GROUP_ASSEMBLIES,
                    role: RegisterChecker::READ_ATTRIBUTE,
                ),
                new AdminLink(
                    label: 'association_admin.menu_finances',
                    route: 'app_admin_association_dues',
                    active: self::GROUP_FINANCES,
                    role: RegisterChecker::FINANCE_READ_ATTRIBUTE,
                ),
                new AdminLink(
                    label: 'association_admin.menu_books',
                    route: 'app_admin_association_books',
                    active: self::GROUP_BOOKS,
                    role: RegisterChecker::FINANCE_READ_ATTRIBUTE,
                ),
                new AdminLink(
                    label: 'association_admin.menu_organization',
                    route: 'app_admin_association_organization',
                    active: self::GROUP_ORGANIZATION,
                    role: RegisterChecker::READ_ATTRIBUTE,
                ),
            ],
            sectionPriority: 60,
        );
    }

    final public function getTabs(): AdminTabs
    {
        $tabs = [
            'register' => ['association_admin.tab_register', 'app_admin_association_register', 'address-book'],
            'offices' => ['association_admin.tab_offices', 'app_admin_association_offices', 'user-tie'],
            'types' => ['association_admin.tab_types', 'app_admin_association_types', 'tags'],
            'assemblies' => ['association_admin.tab_assemblies', 'app_admin_association_assemblies', 'people-group'],
            'board' => ['association_admin.tab_board', 'app_admin_association_board', 'user-tie'],
            'motions' => ['association_admin.tab_motions', 'app_admin_association_motions', 'file-signature'],
            'demands' => ['association_admin.tab_demands', 'app_admin_association_demands', 'hand'],
            'resolutions' => ['association_admin.tab_resolutions', 'app_admin_association_resolutions', 'book'],
            'bulletins' => ['association_admin.tab_bulletins', 'app_admin_association_bulletins', 'bullhorn'],
            'organization' => ['association_admin.tab_organization', 'app_admin_association_organization', 'landmark'],
            'bylaws' => ['association_admin.tab_bylaws', 'app_admin_association_bylaws', 'scroll'],
            'privacy' => ['association_admin.tab_privacy', 'app_admin_association_privacy', 'user-shield'],
            'finances' => ['association_admin.tab_finances', 'app_admin_association_finances', 'piggy-bank'],
            'dues' => ['association_admin.tab_dues', 'app_admin_association_dues', 'list-ol'],
            'charges' => ['association_admin.tab_charges', 'app_admin_association_charges', 'file-invoice'],
            'mandates' => ['association_admin.tab_mandates', 'app_admin_association_mandates', 'signature'],
            'collections' => ['association_admin.tab_collections', 'app_admin_association_collections', 'file-export'],
            'bank' => ['association_admin.tab_bank', 'app_admin_association_bank', 'building-columns'],
            'dunning' => ['association_admin.tab_dunning', 'app_admin_association_dunning', 'bell'],
            'donations' => ['association_admin.tab_donations', 'app_admin_association_donations', 'hand-holding-heart'],
            'receipts' => ['association_admin.tab_receipts', 'app_admin_association_receipts', 'receipt'],
            'books' => ['association_admin.tab_books', 'app_admin_association_books', 'book'],
            'accounts' => ['association_admin.tab_accounts', 'app_admin_association_accounts', 'wallet'],
            'closings' => ['association_admin.tab_closings', 'app_admin_association_closings', 'lock'],
            'reports' => ['association_admin.tab_reports', 'app_admin_association_reports', 'chart-pie'],
            'allowances' => ['association_admin.tab_allowances', 'app_admin_association_allowances', 'hand-holding-dollar'],
            'exports' => ['association_admin.tab_exports', 'app_admin_association_exports', 'file-export'],
            'timely_use' => ['association_admin.tab_timely_use', 'app_admin_association_timely_use', 'hourglass-half'],
            'retention' => ['association_admin.tab_retention', 'app_admin_association_retention', 'box-archive'],
            'legal_values' => ['association_admin.tab_legal_values', 'app_admin_association_legal_values', 'scale-balanced'],
        ];

        $group = [];
        foreach ($tabs as $key => [$label, $route, $icon]) {
            $hidden =
                in_array($key, self::FINANCE_TABS, true) && !$this->isGranted(RegisterChecker::FINANCE_READ_ATTRIBUTE)
                || $key === 'legal_values' && !$this->isGranted('ROLE_ADMIN');
            if (self::GROUPS[$key] !== $this->active() || $hidden) {
                continue;
            }
            $group[] = new AdminTab(
                label: $this->translator->trans($label),
                target: $this->generateUrl($route),
                icon: $icon,
                isActive: $this->activeTab === $key,
            );
        }

        return new AdminTabs($group);
    }

    protected function active(): string
    {
        return self::GROUPS[$this->activeTab];
    }

    protected function mayManage(Request $request): bool
    {
        if ($request->isMethod('POST')) {
            $this->denyAccessUnlessGranted(RegisterChecker::ATTRIBUTE);
        }

        return $this->isGranted(RegisterChecker::ATTRIBUTE);
    }
}
