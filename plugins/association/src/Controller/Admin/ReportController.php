<?php declare(strict_types=1);

namespace Plugin\Association\Controller\Admin;

use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\AdminTop;
use DateTimeImmutable;
use Plugin\Association\Entity\Body;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\Report;
use Plugin\Association\Entity\ReportKind;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Service\AssemblyService;
use Plugin\Association\Service\BooksService;
use Plugin\Association\Service\ChartService;
use Plugin\Association\Service\OrganizationService;
use Plugin\Association\Service\RegisterService;
use Plugin\Association\Service\ReportService;
use Plugin\Association\Service\TimelyUseService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/association/books/reports')]
#[IsGranted(RegisterChecker::FINANCE_READ_ATTRIBUTE)]
final class ReportController extends AbstractFinanceController implements AdminNavigationInterface, AdminTabsInterface
{
    public function __construct(
        TranslatorInterface $translator,
        OrganizationService $organizations,
        private readonly ReportService $reports,
        private readonly BooksService $books,
        private readonly ChartService $chart,
        private readonly TimelyUseService $timelyUse,
        private readonly AssemblyService $assemblies,
        private readonly RegisterService $register,
    ) {
        parent::__construct($translator, 'reports', $organizations);
    }

    #[Route('', name: 'app_admin_association_reports', methods: ['GET'])]
    public function list(Request $request): Response
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return $this->redirectToRoute('app_admin_association_organization');
        }
        $this->chart->setUp($organization);
        $today = $this->books->today();
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $request->query->getString('day')) ?: $today;
        $year = $this->chart->fiscalYear($organization, $day);
        $closedThrough = $organization->getBooksClosedThrough();
        $rangeEnd = $closedThrough !== null && $closedThrough >= $year->start && $closedThrough < $year->end ? $closedThrough : $year->end;

        return $this->render('@Association/admin/reports/list.html.twig', [
            'active' => $this->active(),
            'year' => $year,
            'rangeEnd' => $rangeEnd,
            'previousDay' => $year->previous()->start,
            'nextDay' => $year->end->modify('+1 day'),
            'accounts' => $this->reports->accounts($organization, $year->start, $year->end),
            'counters' => $this->reports->counters($organization, $today),
            'timelyUseApplies' => $this->timelyUse->applies($organization, $year),
            'reports' => $this->reports->all($organization),
            'shortYear' => $this->chart->shortYear($organization, $year),
            'currency' => $organization->getCurrency(),
            'adminTabs' => $this->getTabs(),
            'adminTop' => new AdminTop(info: [$this->heading($this->translator->trans('association_admin_reports.title_year', ['%year%' => $year->label()]))]),
        ]);
    }

    #[Route('/issue', name: 'app_admin_association_reports_issue', methods: ['POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function issue(Request $request): Response
    {
        $organization = $this->organization();
        $this->requireToken($request, 'association_reports_issue');
        $kind = ReportKind::tryFrom($request->request->getString('kind'));
        [$from, $through] = $this->range($request);
        if ($kind === null || $kind === ReportKind::Audit || $from === null || $through === null) {
            $this->addFlash('error', 'association_admin_reports.violation_range');

            return $this->redirectToRoute('app_admin_association_reports');
        }
        $violations = $this->reports->issueViolations($organization, $kind, $from, $through);
        if ($violations !== []) {
            $this->flashAll($violations);

            return $this->redirectToRoute('app_admin_association_reports');
        }
        $report = $this->reports->issue($organization, $kind, $from, $through, $this->actor());

        return $this->redirectToRoute('app_admin_association_reports_show', ['id' => $report->getId()]);
    }

    #[Route('/audit', name: 'app_admin_association_reports_audit', methods: ['POST'])]
    #[IsGranted(RegisterChecker::AUDIT_ATTRIBUTE)]
    public function audit(Request $request): Response
    {
        $organization = $this->organization();
        $this->requireToken($request, 'association_reports_audit');
        [$from, $through] = $this->range($request);
        if ($from === null || $through === null || $from > $through) {
            $this->addFlash('error', 'association_admin_reports.violation_range');

            return $this->redirectToRoute('app_admin_association_reports');
        }
        if (!$organization->isBooksClosedOn($through)) {
            $this->addFlash('error', 'association_admin_reports.violation_open_range');

            return $this->redirectToRoute('app_admin_association_reports');
        }
        $report = $this->reports->draftAudit($organization, $from, $through, $this->actor());
        $this->reports->saveAudit($report, $this->actor());

        return $this->redirectToRoute('app_admin_association_reports_show', ['id' => $report->getId()]);
    }

    #[Route('/{id}', name: 'app_admin_association_reports_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id): Response
    {
        $organization = $this->organization();
        $report = $this->requireReport($organization, $id);
        $user = $this->actor();
        $viewer = $user === null ? null : $this->register->linkedMember($organization, $user);
        $confirmed = [];
        foreach ($this->reports->confirmationsOf($report) as $confirmation) {
            $confirmed[(int) $confirmation->getMember()->getId()] = $confirmation;
        }

        return $this->render('@Association/admin/reports/show.html.twig', [
            'active' => $this->active(),
            'report' => $report,
            'auditors' => $report->getKind() === ReportKind::Audit ? $this->reports->auditors($report) : [],
            'confirmed' => $confirmed,
            'viewer' => $viewer,
            'mayConfirm' =>
                $viewer !== null && $this->isGranted(RegisterChecker::AUDIT_ATTRIBUTE) && $this->reports->confirmViolations($report, $viewer) === [],
            'assemblies' => $this->assemblies->all($organization, Body::Members),
            'mayAttach' => $this->reports->attachViolations($report, null) === [],
            'adminTabs' => $this->getTabs(),
            'adminTop' => new AdminTop(info: [$this->heading(
                $this->translator->trans($report->getKind()->label()),
                sprintf('%s - %s', $report->getRangeStart()->format('Y-m-d'), $report->getRangeEnd()->format('Y-m-d')),
            )], actions: [$this->back('app_admin_association_reports')]),
        ]);
    }

    #[Route('/{id}/audit', name: 'app_admin_association_reports_audit_save', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::AUDIT_ATTRIBUTE)]
    public function saveAudit(Request $request, int $id): Response
    {
        $report = $this->requireReport($this->organization(), $id);
        $this->requireToken($request, 'association_reports_audit_save' . $id);
        if ($report->getKind() !== ReportKind::Audit || $report->isFrozen()) {
            throw $this->createNotFoundException('No audit draft.');
        }
        $auditedOn = DateTimeImmutable::createFromFormat('!Y-m-d', $request->request->getString('audited_on'));
        $report->setAuditedOn($auditedOn === false ? null : $auditedOn);
        $report->setScope(trim($request->request->getString('scope')) ?: null);
        $report->setFindings(trim($request->request->getString('findings')) ?: null);
        $report->setObjections($request->request->getBoolean('objections'));
        $discharge = $request->request->getString('discharge');
        $report->setRecommendsDischarge($discharge === '' ? null : $discharge === '1');
        $this->reports->saveAudit($report, $this->actor());
        $this->flashAll($this->reports->auditViolations($report));

        return $this->redirectToRoute('app_admin_association_reports_show', ['id' => $id]);
    }

    #[Route('/{id}/confirm', name: 'app_admin_association_reports_confirm', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::AUDIT_ATTRIBUTE)]
    public function confirm(Request $request, int $id): Response
    {
        $organization = $this->organization();
        $report = $this->requireReport($organization, $id);
        $this->requireToken($request, 'association_reports_confirm' . $id);
        $user = $this->actor();
        $member = $user === null ? null : $this->register->linkedMember($organization, $user);
        $violations = $member === null
            ? [new TranslatableMessage('association_admin_reports.violation_not_auditor')]
            : $this->reports->confirmViolations($report, $member);
        if ($violations === [] && $member !== null) {
            $this->reports->confirm($report, $member, $this->books->today(), true, $user);
        }
        $this->flashAll($violations);

        return $this->redirectToRoute('app_admin_association_reports_show', ['id' => $id]);
    }

    #[Route('/{id}/confirm-paper', name: 'app_admin_association_reports_confirm_paper', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function confirmPaper(Request $request, int $id): Response
    {
        $organization = $this->organization();
        $report = $this->requireReport($organization, $id);
        $this->requireToken($request, 'association_reports_confirm_paper' . $id);
        $member = null;
        foreach ($this->reports->auditors($report) as $auditor) {
            if ($auditor->getId() === $request->request->getInt('member')) {
                $member = $auditor;
            }
        }
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $request->request->getString('confirmed_on'));
        $violations =
            $member === null || $day === false
                ? [new TranslatableMessage('association_admin_reports.violation_not_auditor')]
                : $this->reports->confirmViolations($report, $member);
        if ($violations === [] && $member !== null && $day !== false) {
            $this->reports->confirm($report, $member, $day, false, $this->actor());
        }
        $this->flashAll($violations);

        return $this->redirectToRoute('app_admin_association_reports_show', ['id' => $id]);
    }

    #[Route('/{id}/attach', name: 'app_admin_association_reports_attach', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function attach(Request $request, int $id): Response
    {
        $organization = $this->organization();
        $report = $this->requireReport($organization, $id);
        $this->requireToken($request, 'association_reports_attach' . $id);
        $assemblyId = $request->request->getInt('assembly');
        $assembly = $assemblyId === 0 ? null : $this->assemblies->find($organization, $assemblyId);
        if ($assemblyId !== 0 && ($assembly === null || $assembly->isBoard())) {
            throw $this->createNotFoundException('Assembly not found in the current association.');
        }
        $violations = $this->reports->attachViolations($report, $assembly);
        if ($violations === []) {
            $this->reports->attach($report, $assembly);
        }
        $this->flashAll($violations);

        return $this->redirectToRoute('app_admin_association_reports_show', ['id' => $id]);
    }

    /**
     * @return array{0: ?DateTimeImmutable, 1: ?DateTimeImmutable}
     */
    private function range(Request $request): array
    {
        $from = DateTimeImmutable::createFromFormat('!Y-m-d', $request->request->getString('from'));
        $through = DateTimeImmutable::createFromFormat('!Y-m-d', $request->request->getString('through'));

        return [$from === false ? null : $from, $through === false ? null : $through];
    }

    private function requireReport(Organization $organization, int $id): Report
    {
        $report = $this->reports->find($organization, $id);
        if ($report === null) {
            throw $this->createNotFoundException('Report not found in the current association.');
        }

        return $report;
    }
}
