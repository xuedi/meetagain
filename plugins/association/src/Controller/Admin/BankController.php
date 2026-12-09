<?php declare(strict_types=1);

namespace Plugin\Association\Controller\Admin;

use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\Actions\AdminTopActionButton;
use App\Admin\Top\AdminTop;
use App\Admin\Top\Infos\AdminTopInfoHtml;
use Plugin\Association\Entity\BankEntry;
use Plugin\Association\Import\RejectedException;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Service\BankService;
use Plugin\Association\Service\ChargeService;
use Plugin\Association\Service\OrganizationService;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/association/bank')]
#[IsGranted(RegisterChecker::FINANCE_READ_ATTRIBUTE)]
final class BankController extends AbstractFinanceController implements AdminNavigationInterface, AdminTabsInterface
{
    public function __construct(
        TranslatorInterface $translator,
        OrganizationService $organizations,
        private readonly BankService $bank,
        private readonly ChargeService $ledger,
    ) {
        parent::__construct($translator, 'bank', $organizations);
    }

    #[Route('', name: 'app_admin_association_bank', methods: ['GET'])]
    public function list(): Response
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return $this->redirectToRoute('app_admin_association_organization');
        }

        $unassigned = $this->bank->unassigned($organization);
        $statementCount = count($this->bank->statements($organization));
        $info = [new AdminTopInfoHtml($this->summary($statementCount, 'association_admin_bank.summary_statements'))];
        $info[] = new AdminTopInfoHtml(
            $unassigned === []
                ? $this->tag('is-success', $this->translator->trans('association_admin_bank.tag_all_assigned'))
                : $this->tag('is-warning', $this->translator->trans('association_admin_bank.tag_unassigned', ['%count%' => count($unassigned)])),
        );
        $actions = [];
        if ($this->isGranted(RegisterChecker::FINANCE_ATTRIBUTE)) {
            $actions[] = new AdminTopActionButton(
                label: $this->translator->trans('association_admin_bank.button_upload'),
                target: $this->generateUrl('app_admin_association_bank_upload'),
                icon: 'file-import',
            );
        }

        return $this->render('@Association/admin/bank/list.html.twig', [
            'active' => $this->active(),
            'statements' => $this->bank->statements($organization),
            'unassigned' => $unassigned,
            'entries' => array_slice($this->bank->entries($organization), 0, 100),
            'adminTabs' => $this->getTabs(),
            'adminTop' => new AdminTop(info: $info, actions: $actions),
        ]);
    }

    #[Route('/upload', name: 'app_admin_association_bank_upload', methods: ['GET', 'POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function upload(Request $request): Response
    {
        $organization = $this->organization();
        $form = $this
            ->createFormBuilder()
            ->add('file', FileType::class, [
                'label' => 'association_admin_bank.field_file',
                'help' => 'association_admin_bank.help_file',
                'constraints' => [new NotNull(), new File(maxSize: BankService::MAX_BYTES)],
            ])
            ->getForm();
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $file = $form->get('file')->getData();
            try {
                $contents = $file instanceof UploadedFile ? (string) file_get_contents($file->getPathname()) : '';
                $statement = $this->bank->import($organization, $contents, $this->actor());
                $this->addFlash('success', $this->translator->trans('association_admin_bank.flash_imported', [
                    '%new%' => $statement->getNewCount(),
                    '%duplicates%' => $statement->getDuplicateCount(),
                    '%refused%' => $statement->getRefusedCount(),
                ]));

                return $this->redirectToRoute('app_admin_association_bank');
            } catch (RejectedException $exception) {
                $form->get('file')->addError(new FormError($this->translator->trans($exception->getMessage(), $exception->parameters)));
            }
        }

        $status = $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK;
        $top = $this->formTop('association_admin_bank.title_upload', $this->back('app_admin_association_bank'));

        return $this->render(
            '@Association/admin/bank/upload.html.twig',
            [
                'active' => $this->active(),
                'form' => $form,
                'adminTabs' => $this->getTabs(),
                'adminTop' => $top,
            ],
            new Response(status: $status),
        );
    }

    #[Route('/entries/{id}', name: 'app_admin_association_bank_entry', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function entry(int $id): Response
    {
        $entry = $this->requireEntry($id);
        $outstanding = [];
        if ($entry->getAssignment() === null && $entry->isCredit()) {
            foreach ($this->ledger->all($entry->getOrganization()) as $row) {
                if ($row['state']->isOutstanding() && $row['open'] > 0) {
                    $outstanding[] = $row;
                }
            }
        }
        $info = [$this->heading($entry->getBookedOn()->format('Y-m-d'))];
        if ($entry->getAssignment() !== null) {
            $info[] = $this->tagInfo('is-success', $entry->getAssignment()->label());
        }

        return $this->render('@Association/admin/bank/entry.html.twig', [
            'active' => $this->active(),
            'entry' => $entry,
            'iban' => $this->bank->maskedIban($entry),
            'suggested' => $this->bank->suggestedCharges($entry),
            'outstanding' => $outstanding,
            'mayRelease' => $this->bank->mayRelease($entry),
            'returnFee' => $this->bank->returnFeeOffer($entry),
            'debit' => $this->bank->debitOf($entry),
            'adminTabs' => $this->getTabs(),
            'adminTop' => new AdminTop(info: $info, actions: [$this->back('app_admin_association_bank')]),
        ]);
    }

    #[Route('/entries/{id}/confirm', name: 'app_admin_association_bank_confirm', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function confirm(Request $request, int $id): Response
    {
        $entry = $this->requireEntry($id);
        $this->requireToken($request, 'association_bank_confirm' . $id);
        if (!$this->bank->confirmSuggestion($entry, $this->actor())) {
            $this->addFlash('error', 'association_admin_bank.flash_not_confirmed');
        }

        return $this->redirectToRoute('app_admin_association_bank_entry', ['id' => $id]);
    }

    #[Route('/entries/{id}/allocate', name: 'app_admin_association_bank_allocate', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function allocate(Request $request, int $id): Response
    {
        $entry = $this->requireEntry($id);
        $this->requireToken($request, 'association_bank_allocate' . $id);
        $amounts = [];
        foreach ($request->request->all('amounts') as $chargeId => $value) {
            $value = trim(str_replace(',', '.', (string) $value));
            if ($value !== '' && is_numeric($value)) {
                $amounts[(int) $chargeId] = (int) round((float) $value * 100);
            }
        }
        $this->flashAll($this->bank->allocate($entry, $amounts, $this->actor()));

        return $this->redirectToRoute('app_admin_association_bank_entry', ['id' => $id]);
    }

    #[Route('/entries/{id}/other', name: 'app_admin_association_bank_other', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function other(Request $request, int $id): Response
    {
        $entry = $this->requireEntry($id);
        $this->requireToken($request, 'association_bank_other' . $id);
        $this->bank->markOtherIncome($entry, $this->actor());

        return $this->redirectToRoute('app_admin_association_bank_entry', ['id' => $id]);
    }

    #[Route('/entries/{id}/release', name: 'app_admin_association_bank_release', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function release(Request $request, int $id): Response
    {
        $entry = $this->requireEntry($id);
        $this->requireToken($request, 'association_bank_release' . $id);
        if (!$this->bank->release($entry, $this->actor())) {
            $this->addFlash('error', 'association_admin_bank.flash_not_released');
        }

        return $this->redirectToRoute('app_admin_association_bank_entry', ['id' => $id]);
    }

    #[Route('/entries/{id}/return-fee', name: 'app_admin_association_bank_return_fee', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function returnFee(Request $request, int $id): Response
    {
        $entry = $this->requireEntry($id);
        $this->requireToken($request, 'association_bank_return_fee' . $id);
        $fee = $this->bank->returnFeeOffer($entry);
        $debit = $this->bank->debitOf($entry);
        if ($fee !== null && $debit !== null) {
            $charge = $this->bank->chargeReturnFee($debit, $fee, $this->actor());

            return $this->redirectToRoute('app_admin_association_charges_show', ['id' => $charge->getId()]);
        }

        return $this->redirectToRoute('app_admin_association_bank_entry', ['id' => $id]);
    }

    private function requireEntry(int $id): BankEntry
    {
        $entry = $this->bank->find($this->organization(), $id);
        if ($entry === null) {
            throw $this->createNotFoundException('Bank entry not found in the current association.');
        }

        return $entry;
    }
}
