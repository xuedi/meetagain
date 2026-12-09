<?php declare(strict_types=1);

namespace Plugin\Association\Controller\Admin;

use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\AdminTop;
use DateTimeImmutable;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Service\BooksExportService;
use Plugin\Association\Service\BooksService;
use Plugin\Association\Service\ChartService;
use Plugin\Association\Service\OrganizationService;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Constraints\Range;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/association/books/exports')]
#[IsGranted(RegisterChecker::FINANCE_READ_ATTRIBUTE)]
final class ExportController extends AbstractFinanceController implements AdminNavigationInterface, AdminTabsInterface
{
    public function __construct(
        TranslatorInterface $translator,
        OrganizationService $organizations,
        private readonly BooksExportService $exports,
        private readonly BooksService $books,
        private readonly ChartService $chart,
    ) {
        parent::__construct($translator, 'exports', $organizations);
    }

    #[Route('', name: 'app_admin_association_exports', methods: ['GET', 'POST'])]
    public function list(Request $request): Response
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return $this->redirectToRoute('app_admin_association_organization');
        }
        $settings = $this
            ->createFormBuilder($organization, ['data_class' => $organization::class, 'disabled' => !$this->mayManageFinances($request)])
            ->add('datevConsultant', IntegerType::class, [
                'label' => 'association_admin_exports.field_consultant',
                'required' => false,
                'constraints' => [new Range(min: 1001, max: 9_999_999)],
            ])
            ->add('datevClient', IntegerType::class, [
                'label' => 'association_admin_exports.field_client',
                'required' => false,
                'constraints' => [new Range(min: 1, max: 99_999)],
            ])
            ->add('datevAccountLength', IntegerType::class, [
                'label' => 'association_admin_exports.field_account_length',
                'help' => 'association_admin_exports.help_account_length',
                'constraints' => [new NotNull(), new Range(min: 4, max: 8)],
            ])
            ->getForm();
        $settings->handleRequest($request);
        if ($settings->isSubmitted() && $settings->isValid()) {
            $this->organizations->save($organization);

            return $this->redirectToRoute('app_admin_association_exports');
        }
        $year = $this->chart->fiscalYear($organization, $this->books->today());
        $previous = $year->previous();

        return $this->render('@Association/admin/exports/list.html.twig', [
            'active' => $this->active(),
            'exporters' => $this->exports->exporters(),
            'log' => $this->exports->log($organization),
            'settings' => $settings,
            'from' => $previous->start,
            'through' => $previous->end,
            'adminTabs' => $this->getTabs(),
            'adminTop' => new AdminTop(info: [$this->heading($this->translator->trans('association_admin_exports.title'))]),
        ]);
    }

    #[Route('/download', name: 'app_admin_association_exports_download', methods: ['POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function download(Request $request): Response
    {
        $organization = $this->organization();
        $this->requireToken($request, 'association_exports_download');
        $exporter = $this->exports->exporter($request->request->getString('exporter'));
        $from = DateTimeImmutable::createFromFormat('!Y-m-d', $request->request->getString('from'));
        $through = DateTimeImmutable::createFromFormat('!Y-m-d', $request->request->getString('through'));
        if ($exporter === null || $from === false || $through === false) {
            $this->addFlash('error', 'association_admin_reports.violation_range');

            return $this->redirectToRoute('app_admin_association_exports');
        }
        $refusals = $this->exports->refusals($organization, $exporter, $from, $through);
        if ($refusals !== []) {
            $this->flashAll($refusals);

            return $this->redirectToRoute('app_admin_association_exports');
        }
        $file = $this->exports->export($organization, $exporter, $from, $through, $this->actor());
        $response = new Response($file->contents);
        $response->headers->set('Content-Type', $file->mimeType);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $file->name));

        return $response;
    }
}
