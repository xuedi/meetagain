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
    public const string ACTIVE = 'association';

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
                    label: 'association_admin.menu',
                    route: 'app_admin_association_register',
                    active: self::ACTIVE,
                    role: RegisterChecker::READ_ATTRIBUTE,
                ),
            ],
            sectionPriority: 60,
        );
    }

    final public function getTabs(): AdminTabs
    {
        return new AdminTabs([
            new AdminTab(
                label: $this->translator->trans('association_admin.tab_register'),
                target: $this->generateUrl('app_admin_association_register'),
                icon: 'address-book',
                isActive: $this->activeTab === 'register',
            ),
            new AdminTab(
                label: $this->translator->trans('association_admin.tab_offices'),
                target: $this->generateUrl('app_admin_association_offices'),
                icon: 'user-tie',
                isActive: $this->activeTab === 'offices',
            ),
            new AdminTab(
                label: $this->translator->trans('association_admin.tab_bulletins'),
                target: $this->generateUrl('app_admin_association_bulletins'),
                icon: 'bullhorn',
                isActive: $this->activeTab === 'bulletins',
            ),
            new AdminTab(
                label: $this->translator->trans('association_admin.tab_types'),
                target: $this->generateUrl('app_admin_association_types'),
                icon: 'tags',
                isActive: $this->activeTab === 'types',
            ),
            new AdminTab(
                label: $this->translator->trans('association_admin.tab_bylaws'),
                target: $this->generateUrl('app_admin_association_bylaws'),
                icon: 'scroll',
                isActive: $this->activeTab === 'bylaws',
            ),
            new AdminTab(
                label: $this->translator->trans('association_admin.tab_privacy'),
                target: $this->generateUrl('app_admin_association_privacy'),
                icon: 'user-shield',
                isActive: $this->activeTab === 'privacy',
            ),
            new AdminTab(
                label: $this->translator->trans('association_admin.tab_organization'),
                target: $this->generateUrl('app_admin_association_organization'),
                icon: 'landmark',
                isActive: $this->activeTab === 'organization',
            ),
        ]);
    }

    protected function mayManage(Request $request): bool
    {
        if ($request->isMethod('POST')) {
            $this->denyAccessUnlessGranted(RegisterChecker::ATTRIBUTE);
        }

        return $this->isGranted(RegisterChecker::ATTRIBUTE);
    }
}
