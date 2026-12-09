<?php declare(strict_types=1);

namespace Plugin\Association\Controller\Admin;

use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\Actions\AdminTopActionButton;
use App\Admin\Top\AdminTop;
use App\Admin\Top\Infos\AdminTopInfoHtml;
use Plugin\Association\Entity\Donation;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\Receipt;
use Plugin\Association\Entity\ReceiptKind;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Service\DonationService;
use Plugin\Association\Service\OrganizationService;
use Plugin\Association\Service\ReceiptService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/association/receipts')]
#[IsGranted(RegisterChecker::FINANCE_READ_ATTRIBUTE)]
final class ReceiptController extends AbstractFinanceController implements AdminNavigationInterface, AdminTabsInterface
{
    public function __construct(
        TranslatorInterface $translator,
        OrganizationService $organizations,
        private readonly ReceiptService $receipts,
        private readonly DonationService $donations,
    ) {
        parent::__construct($translator, 'receipts', $organizations);
    }

    #[Route('', name: 'app_admin_association_receipts', methods: ['GET'])]
    public function list(): Response
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return $this->redirectToRoute('app_admin_association_organization');
        }

        $receiptable = $this->donations->receiptable($organization);
        $lastDay = $this->receipts->lastReceiptDay($organization);
        $issues = $this->receipts->issuesReceipts($organization);
        $receiptCount = count($this->receipts->all($organization));
        $info = [new AdminTopInfoHtml($this->summary($receiptCount, 'association_admin_receipts.summary_total'))];
        if (!$issues) {
            $info[] = $this->tagInfo('is-light', 'association_admin_receipts.tag_no_receipts');
        } elseif ($lastDay === null) {
            $info[] = $this->tagInfo('is-danger', 'association_admin_receipts.tag_no_notice');
        } else {
            $days = (int) $this->receipts->today()->diff($lastDay)->format('%r%a');
            $info[] = new AdminTopInfoHtml(
                $days < 0
                    ? $this->tag('is-danger', $this->translator->trans('association_admin_receipts.tag_expired', ['%date%' => $lastDay->format('Y-m-d')]))
                    : $this->tag($days < 90 ? 'is-warning' : 'is-success', $this->translator->trans('association_admin_receipts.tag_window', [
                        '%date%' => $lastDay->format('Y-m-d'),
                        '%days%' => $days,
                    ])),
            );
        }

        return $this->render('@Association/admin/receipts/list.html.twig', [
            'active' => $this->active(),
            'receipts' => $this->receipts->all($organization),
            'receiptable' => $receiptable,
            'collectives' => $this->receipts->collectiveCandidates($organization, $receiptable),
            'issues' => $issues,
            'currency' => $organization->getCurrency(),
            'adminTabs' => $this->getTabs(),
            'adminTop' => new AdminTop(info: $info),
        ]);
    }

    #[Route('/preview', name: 'app_admin_association_receipts_preview', methods: ['GET'])]
    public function preview(Request $request): Response
    {
        $organization = $this->organization();
        $kind = ReceiptKind::tryFrom((string) $request->query->get('kind')) ?? ReceiptKind::Money;
        $donations = $this->selected($organization, (string) $request->query->get('ids'));
        $refusals = $this->receipts->refusals($organization, $kind, $donations);
        $body = $refusals === [] || $donations !== [] ? $this->receipts->render($organization, $kind, $donations, '-', $this->receipts->today()) : '';
        $ids = [];
        foreach ($donations as $donation) {
            $ids[] = (int) $donation->getId();
        }

        return $this->render('@Association/admin/receipts/preview.html.twig', [
            'active' => $this->active(),
            'kind' => $kind,
            'ids' => implode(',', $ids),
            'body' => $body,
            'refusals' => $refusals,
            'adminTabs' => $this->getTabs(),
            'adminTop' => $this->formTop('association_admin_receipts.title_preview', $this->back('app_admin_association_receipts')),
        ]);
    }

    #[Route('/issue', name: 'app_admin_association_receipts_issue', methods: ['POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function issue(Request $request): Response
    {
        $organization = $this->organization();
        $this->requireToken($request, 'association_receipts_issue');
        $kind = ReceiptKind::tryFrom((string) $request->request->get('kind')) ?? ReceiptKind::Money;
        $ids = (string) $request->request->get('ids');
        $receipt = $this->receipts->issue($organization, $kind, $this->selected($organization, $ids), $this->actor());
        if ($receipt instanceof Receipt) {
            return $this->redirectToRoute('app_admin_association_receipts_show', ['id' => $receipt->getId()]);
        }
        $this->flashAll($receipt);

        return $this->redirectToRoute('app_admin_association_receipts_preview', ['kind' => $kind->value, 'ids' => $ids]);
    }

    #[Route('/{id}', name: 'app_admin_association_receipts_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id): Response
    {
        $receipt = $this->requireReceipt($id);
        $info = [$this->heading($receipt->getNumber())];
        $info[] = new AdminTopInfoHtml(
            $receipt->isCancelled()
                ? $this->tag('is-light', $this->translator->trans('association_admin_receipts.tag_cancelled'))
                : $this->tag('is-success', $this->translator->trans('association_admin_receipts.tag_valid')),
        );
        $actions = [new AdminTopActionButton(
            label: $this->translator->trans('association_admin_receipts.button_print'),
            target: $this->generateUrl('app_admin_association_receipts_print', ['id' => $id]),
            icon: 'print',
        )];
        $actions[] = $this->back('app_admin_association_receipts');

        return $this->render('@Association/admin/receipts/show.html.twig', [
            'active' => $this->active(),
            'receipt' => $receipt,
            'donations' => $this->receipts->donationsOf($receipt),
            'intact' => hash_equals($receipt->getChecksum(), hash('sha256', $receipt->getBody())),
            'adminTabs' => $this->getTabs(),
            'adminTop' => new AdminTop(info: $info, actions: $actions),
        ]);
    }

    #[Route('/{id}/print', name: 'app_admin_association_receipts_print', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function print(int $id): Response
    {
        $receipt = $this->requireReceipt($id);

        return $this->render('@Association/receipts/print.html.twig', [
            'receipt' => $receipt,
            'back' => $this->generateUrl('app_admin_association_receipts_show', ['id' => $id]),
        ]);
    }

    #[Route('/{id}/cancel', name: 'app_admin_association_receipts_cancel', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function cancel(Request $request, int $id): Response
    {
        $receipt = $this->requireReceipt($id);
        $this->requireToken($request, 'association_receipts_cancel' . $id);
        $reason = trim((string) $request->request->get('reason'));
        if ($reason === '') {
            $this->addFlash('error', 'association_admin_receipts.flash_reason_required');
        } else {
            $this->receipts->cancel($receipt, $reason, $this->actor());
        }

        return $this->redirectToRoute('app_admin_association_receipts_show', ['id' => $id]);
    }

    /**
     * @return list<Donation>
     */
    private function selected(Organization $organization, string $ids): array
    {
        $donations = [];
        foreach (explode(',', $ids) as $id) {
            $donation = ctype_digit($id) ? $this->donations->find($organization, (int) $id) : null;
            if ($donation !== null) {
                $donations[] = $donation;
            }
        }

        return $donations;
    }

    private function requireReceipt(int $id): Receipt
    {
        $receipt = $this->receipts->find($this->organization(), $id);
        if ($receipt === null) {
            throw $this->createNotFoundException('Receipt not found in the current association.');
        }

        return $receipt;
    }
}
