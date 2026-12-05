<?php declare(strict_types=1);

namespace App\Controller\Admin\Support;

use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\Actions\AdminTopActionButton;
use App\Admin\Top\Actions\AdminTopActionForm;
use App\Admin\Top\AdminTop;
use App\Admin\Top\Infos\AdminTopInfoHtml;
use App\Entity\ImageReport;
use App\Service\Media\ImageLocationService;
use App\Service\Media\ImageReportService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/support/reports')]
#[IsGranted('ROLE_ADMIN')]
final class ReportsController extends AbstractSupportController implements AdminNavigationInterface, AdminTabsInterface
{
    public function __construct(
        TranslatorInterface $translator,
        private readonly ImageReportService $imageReportService,
        private readonly ImageLocationService $imageLocationService,
    ) {
        parent::__construct($translator, 'reports');
    }

    #[Route('', name: 'app_admin_support_reports')]
    public function list(): Response
    {
        $reports = $this->imageReportService->findNewestFirst();

        $openCount = 0;
        foreach ($reports as $report) {
            if (!$report->isOpen()) {
                continue;
            }

            $openCount++;
        }
        $totalCount = count($reports);

        $info = [
            new AdminTopInfoHtml(sprintf('<strong>%d</strong>&nbsp;%s', $totalCount, $this->translator->trans('admin_support.summary_total_reports'))),
        ];
        $info[] = $openCount > 0
            ? new AdminTopInfoHtml(sprintf(
                '<span class="tag is-warning is-medium">%d&nbsp;%s</span>',
                $openCount,
                $this->translator->trans('admin_support.summary_open_reports'),
            ))
            : new AdminTopInfoHtml(sprintf('<span class="tag is-success is-medium">%s</span>', $this->translator->trans('admin_support.summary_all_resolved')));

        $adminTop = new AdminTop(info: $info);

        return $this->render('admin/support/reports.html.twig', [
            'active' => 'support',
            'reports' => $reports,
            'adminTop' => $adminTop,
            'adminTabs' => $this->getTabs(),
        ]);
    }

    #[Route('/{id}', name: 'app_admin_support_report_show', requirements: ['id' => '\d+'])]
    public function show(int $id): Response
    {
        $report = $this->imageReportService->find($id);
        if ($report === null) {
            throw $this->createNotFoundException();
        }

        $location = $report->getImage() !== null ? $this->imageLocationService->locate($report->getImage()) : null;

        $statusVariant = $report->isOpen() ? 'is-warning' : 'is-success';
        $statusKey = $report->isOpen() ? 'admin_support.status_open' : 'admin_support.status_resolved';

        $idLabel = $this->translator->trans('admin_support.label_id');
        $statusLabel = $this->translator->trans($statusKey);

        $info = [
            new AdminTopInfoHtml(sprintf(
                '<strong>%s</strong>&nbsp;<code>%d</code>',
                htmlspecialchars($idLabel, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                $report->getId(),
            )),
            new AdminTopInfoHtml(sprintf(
                '<span class="tag %s is-medium">%s</span>',
                $statusVariant,
                htmlspecialchars($statusLabel, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            )),
        ];

        $actions = [];
        if ($report->isOpen()) {
            $actions[] = new AdminTopActionForm(
                label: $this->translator->trans('admin_support.button_mark_resolved'),
                target: $this->generateUrl('app_admin_support_report_resolve', ['id' => $report->getId()]),
                csrfTokenId: 'app_admin_support_report_resolve' . $report->getId(),
                icon: 'check',
                variant: 'is-warning',
            );
        }
        if ($report->getImage() !== null) {
            $actions[] = new AdminTopActionButton(
                label: $this->translator->trans('admin_support.button_image_details'),
                target: $this->generateUrl('app_admin_system_images_show', ['id' => $report->getImage()->getId()]),
                icon: 'magnifying-glass',
            );
        }
        $actions[] = new AdminTopActionButton(
            label: $this->translator->trans('admin_support.button_back'),
            target: $this->generateUrl('app_admin_support_reports'),
            icon: 'arrow-left',
        );

        $adminTop = new AdminTop(info: $info, actions: $actions);

        return $this->render('admin/support/report_show.html.twig', [
            'active' => 'support',
            'report' => $report,
            'location' => $location,
            'adminTop' => $adminTop,
            'adminTabs' => $this->getTabs(),
        ]);
    }

    #[Route('/resolve/{id}', name: 'app_admin_support_report_resolve', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function resolve(Request $request, int $id): Response
    {
        if (!$this->isCsrfTokenValid('app_admin_support_report_resolve' . $id, (string) $request->request->get('_token'))) {
            throw new BadRequestHttpException('Invalid CSRF token.');
        }
        $report = $this->imageReportService->find($id);
        if ($report instanceof ImageReport) {
            $this->imageReportService->resolve($report);
        }

        return $this->redirectToRoute('app_admin_support_reports');
    }
}
