<?php declare(strict_types=1);

namespace Module\Acknowledgement\Internal\Controller;

use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Section\AdminCollapsibleSection;
use App\Admin\Section\Items\AdminSectionTextItem;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\Actions\AdminTopActionButton;
use App\Admin\Top\AdminTop;
use App\Admin\Top\Infos\AdminTopInfoHtml;
use App\Controller\Admin\Logs\AbstractLogsController;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Module\Acknowledgement\Contract\Outcome;
use Module\Acknowledgement\Contract\PageSourceInterface;
use Module\Acknowledgement\Internal\Audience;
use Module\Acknowledgement\Internal\Checksums;
use Module\Acknowledgement\Internal\Comparison\BlockDiff;
use Module\Acknowledgement\Internal\Comparison\Change;
use Module\Acknowledgement\Internal\Comparison\Comparator;
use Module\Acknowledgement\Internal\Entity\Page;
use Module\Acknowledgement\Internal\Entity\Version;
use Module\Acknowledgement\Internal\History;
use Module\Acknowledgement\Internal\State;
use Module\Acknowledgement\Internal\Watchlist;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/logs/page-versions')]
#[IsGranted('ROLE_ADMIN')]
final class AdminController extends AbstractLogsController implements AdminNavigationInterface, AdminTabsInterface
{
    private const int SHORT_CHECKSUM = 8;

    public function __construct(
        TranslatorInterface $translator,
        private readonly EntityManagerInterface $em,
        private readonly History $history,
        private readonly PageSourceInterface $source,
        private readonly Watchlist $watchlist,
        private readonly Audience $audience,
        private readonly Comparator $comparator,
        private readonly Checksums $checksums,
    ) {
        parent::__construct($translator, 'page_versions');
    }

    #[Route('', name: 'app_admin_page_version', methods: ['GET'])]
    public function list(Request $request): Response
    {
        $rows = [];
        $open = 0;
        foreach ($this->watchlist->pages() as $page) {
            $state = $this->watchlist->stateOf($page);
            if ($state->isApprovable()) {
                ++$open;
            }
            $asking = $this->history->newestAsking($page);
            $rows[] = [
                'page' => $page,
                'title' => $this->watchlist->title($page, $request->getLocale()),
                'slug' => $this->source->find($page->getCmsId())?->slug,
                'state' => $state,
                'newest' => $this->history->newest($page),
                'asking' => $asking,
                'counts' => $asking === null ? null : $this->history->counts($asking),
            ];
        }

        $info = [
            new AdminTopInfoHtml(sprintf('<strong>%d</strong>&nbsp;%s', count($rows), $this->translator->trans('admin_page_version.summary_watched'))),
        ];
        if ($rows !== []) {
            $info[] = $this->openTag($open);
        }
        $adminTop = new AdminTop(info: $info, actions: [
            new AdminTopActionButton(
                label: $this->translator->trans('admin_page_version.button_configure'),
                target: $this->generateUrl('app_admin_page_version_configure'),
                icon: 'cog',
            ),
        ]);

        return $this->render('@Acknowledgement/admin/list.html.twig', $this->frame($adminTop) + ['rows' => $rows]);
    }

    #[Route('/configure', name: 'app_admin_page_version_configure', methods: ['GET'])]
    public function configure(Request $request): Response
    {
        $rows = [];
        $watched = [];
        foreach ($this->watchlist->pages() as $page) {
            $watched[$page->getCmsId()] = true;
            $rows[] = [
                'page' => $page,
                'title' => $this->watchlist->title($page, $request->getLocale()),
                'slug' => $this->source->find($page->getCmsId())?->slug,
                'mayUnwatch' => $this->watchlist->mayUnwatch($page),
            ];
        }

        $choices = [];
        foreach ($this->source->pages() as $reference) {
            if (!isset($watched[$reference->id])) {
                $choices[$reference->id] = sprintf('%s - %s (#%d)', $reference->slug, $reference->title($request->getLocale()), $reference->id);
            }
        }
        asort($choices, SORT_NATURAL | SORT_FLAG_CASE);

        $adminTop = new AdminTop(info: [
            new AdminTopInfoHtml(sprintf('<strong>%d</strong>&nbsp;%s', count($rows), $this->translator->trans('admin_page_version.summary_watched'))),
        ], actions: [$this->back('app_admin_page_version')]);

        return $this->render('@Acknowledgement/admin/configure.html.twig', $this->frame($adminTop) + ['rows' => $rows, 'choices' => $choices]);
    }

    #[Route('/configure/watch', name: 'app_admin_page_version_watch', methods: ['POST'])]
    public function watch(Request $request, #[CurrentUser] User $admin): RedirectResponse
    {
        $this->assertToken($request, 'app_admin_page_version_watch');
        if (!$this->watchlist->watch($request->request->getInt('page'), $admin)) {
            $this->addFlash('error', 'admin_page_version.flash_not_watchable');
        }

        return $this->redirectToRoute('app_admin_page_version_configure');
    }

    #[Route('/{id}/unwatch', name: 'app_admin_page_version_unwatch', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function unwatch(int $id, Request $request, #[CurrentUser] User $admin): RedirectResponse
    {
        $this->assertToken($request, 'app_admin_page_version_unwatch' . $id);
        if (!$this->watchlist->unwatch($this->page($id), $admin)) {
            $this->addFlash('error', 'admin_page_version.flash_unwatch_refused');
        }

        return $this->redirectToRoute('app_admin_page_version_configure');
    }

    #[Route('/{id}', name: 'app_admin_page_version_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id, Request $request): Response
    {
        $page = $this->page($id);
        $live = $this->source->content($page->getCmsId());
        $state = $this->watchlist->stateOf($page);
        $history = $this->history->of($page);
        $newest = $history[0] ?? null;

        $diffs = $live === null ? [] : $this->comparator->compare($newest?->getContent(), $live);
        $locales = [];
        foreach ($diffs as $locale => $diff) {
            $blocks = [];
            foreach ($diff->blocks as $index => $block) {
                $blocks[] = ['diff' => $block, 'section' => $this->blockSection($locale, $index, $block)];
            }
            $locales[$locale] = ['diff' => $diff, 'blocks' => $blocks];
        }

        $versions = [];
        foreach ($history as $version) {
            $versions[] = [
                'version' => $version,
                'approvedBy' => $this->em->find(User::class, $version->getApprovedByUserId())?->getName(),
                'counts' => $version->isConsentRequired() ? $this->history->counts($version) : null,
            ];
        }

        $title = htmlspecialchars($this->watchlist->title($page, $request->getLocale()));
        $info = [
            new AdminTopInfoHtml(sprintf('<strong>%s</strong>', $title)),
            new AdminTopInfoHtml(sprintf('<span class="tag %s is-medium">%s</span>', $state->tagVariant(), $this->stateLabel($state, $newest))),
        ];
        $actions = [];
        if ($live !== null) {
            $actions[] = new AdminTopActionButton(
                label: $this->translator->trans('admin_page_version.button_edit_page'),
                target: $this->generateUrl('app_admin_cms_edit', ['id' => $page->getCmsId()]),
                icon: 'edit',
            );
        }
        $actions[] = $this->back('app_admin_page_version');

        return $this->render(
            '@Acknowledgement/admin/show.html.twig',
            $this->frame(new AdminTop(info: $info, actions: $actions))
            + [
                'page' => $page,
                'mayBeMandatory' => $this->audience->isEveryone($page),
                'state' => $state,
                'newest' => $newest,
                'liveChecksum' => $live === null ? null : $this->checksums->ofPage($live),
                'locales' => $locales,
                'versions' => $versions,
            ],
        );
    }

    #[Route('/{id}/approve', name: 'app_admin_page_version_approve', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function approve(int $id, Request $request, #[CurrentUser] User $admin): RedirectResponse
    {
        $this->assertToken($request, 'app_admin_page_version_approve' . $id);
        $version = $this->watchlist->approve(
            $this->page($id),
            $request->request->getString('checksum'),
            $request->request->getBoolean('consent_required'),
            $request->request->getBoolean('show_diff'),
            $admin,
            $request->request->getBoolean('mandatory'),
        );
        if ($version === null) {
            $this->addFlash('error', 'admin_page_version.flash_not_approved');
        }

        return $this->redirectToRoute('app_admin_page_version_show', ['id' => $id]);
    }

    #[Route('/{id}/versions/{number}', name: 'app_admin_page_version_answers', requirements: ['id' => '\d+', 'number' => '\d+'], methods: ['GET'])]
    public function answers(int $id, int $number, Request $request): Response
    {
        $page = $this->page($id);
        $version = $this->history->numbered($page, $number);
        if ($version === null || !$version->isConsentRequired()) {
            throw $this->createNotFoundException();
        }

        $acknowledged = $this->history->answers($version, Outcome::Acknowledged);
        $declined = $this->history->answers($version, Outcome::Declined);
        $userIds = [];
        foreach ([...$acknowledged, ...$declined] as $record) {
            $userIds[] = $record->getUserId();
        }
        $names = [];
        foreach ($this->em->getRepository(User::class)->findBy(['id' => $userIds]) as $user) {
            $names[(int) $user->getId()] = $user->getName();
        }

        $title = htmlspecialchars($this->watchlist->title($page, $request->getLocale()));
        $versionLabel = $this->translator->trans('admin_page_version.version_number', ['%number%' => $number]);
        $adminTop = new AdminTop(info: [
            new AdminTopInfoHtml(sprintf('<strong>%s</strong>', $title)),
            new AdminTopInfoHtml(sprintf('<strong>%s</strong>', $versionLabel)),
        ], actions: [$this->back('app_admin_page_version_show', ['id' => $id])]);

        return $this->render(
            '@Acknowledgement/admin/answers.html.twig',
            $this->frame($adminTop)
            + [
                'version' => $version,
                'isSuperseded' => $this->history->newestAsking($page) !== $version,
                'acknowledged' => $acknowledged,
                'declined' => $declined,
                'pending' => $this->audience->waiting($version),
                'names' => $names,
            ],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function frame(AdminTop $adminTop): array
    {
        return ['active' => 'logs', 'adminTop' => $adminTop, 'adminTabs' => $this->getTabs()];
    }

    private function page(int $id): Page
    {
        $page = $this->watchlist->find($id);
        if ($page === null) {
            throw $this->createNotFoundException();
        }

        return $page;
    }

    private function assertToken(Request $request, string $tokenId): void
    {
        if (!$this->isCsrfTokenValid($tokenId, $request->request->getString('_token'))) {
            throw new BadRequestHttpException('Invalid CSRF token.');
        }
    }

    private function blockSection(string $locale, int $index, BlockDiff $block): AdminCollapsibleSection
    {
        $checksums = [];
        foreach ([$block->checksumBefore, $block->checksumAfter] as $checksum) {
            if ($checksum !== null) {
                $checksums[] = substr($checksum, 0, self::SHORT_CHECKSUM);
            }
        }

        return new AdminCollapsibleSection(
            id: sprintf('block-%s-%d', $locale, $index),
            left: [
                new AdminSectionTextItem($block->type, 'has-text-weight-semibold mr-3'),
                new AdminSectionTextItem($this->translator->trans($block->change->label()), 'tag ' . $block->change->tagVariant()),
            ],
            right: [new AdminSectionTextItem(implode(' - ', array_unique($checksums)), 'is-family-monospace is-size-7 has-text-grey mr-3')],
            openByDefault: $block->change !== Change::Unchanged,
        );
    }

    private function openTag(int $open): AdminTopInfoHtml
    {
        $variant = 'is-success';
        $label = $this->translator->trans('admin_page_version.summary_all_approved');
        if ($open > 0) {
            $variant = 'is-danger';
            $label = $this->translator->trans('admin_page_version.summary_to_approve', ['%count%' => $open]);
        }

        return new AdminTopInfoHtml(sprintf('<span class="tag %s is-medium">%s</span>', $variant, $label));
    }

    private function stateLabel(State $state, ?Version $newest): string
    {
        return $this->translator->trans($state->label(), ['%number%' => $newest?->getNumber() ?? 0]);
    }

    /**
     * @param array<string, int> $parameters
     */
    private function back(string $route, array $parameters = []): AdminTopActionButton
    {
        return new AdminTopActionButton(
            label: $this->translator->trans('global.button_back'),
            target: $this->generateUrl($route, $parameters),
            icon: 'arrow-left',
        );
    }
}
