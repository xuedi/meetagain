<?php declare(strict_types=1);

namespace Plugin\Association\Controller\Admin;

use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\Actions\AdminTopActionButton;
use App\Admin\Top\Actions\AdminTopActionForm;
use App\Admin\Top\AdminTop;
use App\Admin\Top\Infos\AdminTopInfoHtml;
use DateTimeImmutable;
use Plugin\Association\Entity\Collection;
use Plugin\Association\Entity\CollectionState;
use Plugin\Association\Entity\Debit;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Service\BankService;
use Plugin\Association\Service\CollectionService;
use Plugin\Association\Service\MandateService;
use Plugin\Association\Service\OrganizationService;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/association/collections')]
#[IsGranted(RegisterChecker::FINANCE_READ_ATTRIBUTE)]
final class CollectionController extends AbstractFinanceController implements AdminNavigationInterface, AdminTabsInterface
{
    public function __construct(
        TranslatorInterface $translator,
        OrganizationService $organizations,
        private readonly CollectionService $collections,
        private readonly MandateService $mandates,
        private readonly BankService $bank,
    ) {
        parent::__construct($translator, 'collections', $organizations);
    }

    #[Route('', name: 'app_admin_association_collections', methods: ['GET'])]
    public function list(): Response
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return $this->redirectToRoute('app_admin_association_organization');
        }

        $rows = [];
        foreach ($this->collections->all($organization) as $collection) {
            $rows[] = ['collection' => $collection, 'state' => $this->collections->stateOf($collection)];
        }
        $info = [new AdminTopInfoHtml($this->summary(count($rows), 'association_admin_collections.summary_total'))];
        if (!$organization->collectsDebits()) {
            $info[] = $this->tagInfo('is-warning', 'association_admin_collections.tag_no_settings');
        }
        $actions = [];
        if ($this->isGranted(RegisterChecker::FINANCE_ATTRIBUTE) && $organization->collectsDebits()) {
            $actions[] = new AdminTopActionButton(
                label: $this->translator->trans('association_admin_collections.button_new'),
                target: $this->generateUrl('app_admin_association_collections_new'),
                icon: 'plus',
            );
        }

        return $this->render('@Association/admin/collections/list.html.twig', [
            'active' => $this->active(),
            'rows' => $rows,
            'adminTabs' => $this->getTabs(),
            'adminTop' => new AdminTop(info: $info, actions: $actions),
        ]);
    }

    #[Route('/new', name: 'app_admin_association_collections_new', methods: ['GET', 'POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function new(Request $request): Response
    {
        $organization = $this->organization();
        $form = $this->createFormBuilder(['dueOn' => $this->collections->suggestedDueOn($organization)])->add('dueOn', DateType::class, [
            'label' => 'association_admin_collections.field_due_on',
            'help' => 'association_admin_collections.help_due_on',
            'widget' => 'single_text',
            'input' => 'datetime_immutable',
            'html5' => false,
            'format' => 'yyyy-MM-dd',
            'constraints' => [new NotNull()],
        ])->getForm();
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $dueOn = $form->get('dueOn')->getData();
            $refusals = $dueOn instanceof DateTimeImmutable ? $this->collections->createRefusals($organization, $dueOn) : [];
            $this->addErrors($form, $refusals);
            if ($dueOn instanceof DateTimeImmutable && $refusals === []) {
                $collection = $this->collections->create($organization, $dueOn, $this->actor());

                return $this->redirectToRoute('app_admin_association_collections_show', ['id' => $collection->getId()]);
            }
        }

        return $this->render('@Association/admin/collections/new.html.twig', [
            'active' => $this->active(),
            'form' => $form,
            'adminTabs' => $this->getTabs(),
            'adminTop' => $this->formTop('association_admin_collections.title_new', $this->back('app_admin_association_collections')),
        ]);
    }

    #[Route('/{id}', name: 'app_admin_association_collections_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id): Response
    {
        $collection = $this->requireCollection($id);
        $state = $this->collections->stateOf($collection);
        $rows = [];
        foreach ($collection->getDebits() as $debit) {
            $rows[] = [
                'debit' => $debit,
                'iban' => $this->mandates->maskedIban($debit->getMandate()),
                'notified' => $this->collections->isNotified($debit),
            ];
        }

        return $this->render('@Association/admin/collections/show.html.twig', [
            'active' => $this->active(),
            'collection' => $collection,
            'state' => $state,
            'rows' => $rows,
            'refusals' => $collection->isExported() ? [] : $this->collections->exportRefusals($collection),
            'adminTabs' => $this->getTabs(),
            'adminTop' => $this->top($collection, $state),
        ]);
    }

    #[Route('/{id}/notify', name: 'app_admin_association_collections_notify', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function notify(Request $request, int $id): Response
    {
        $collection = $this->requireCollection($id);
        $this->requireToken($request, 'association_collections_notify' . $id);
        $counts = $this->collections->preNotify($collection, $this->actor());
        $this->addFlash('success', $this->translator->trans('association_admin_collections.flash_notified', [
            '%mailed%' => $counts['mailed'],
            '%letters%' => $counts['letters'],
        ]));

        return $this->redirectToRoute('app_admin_association_collections_show', ['id' => $id]);
    }

    #[Route('/{id}/export', name: 'app_admin_association_collections_export', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function export(Request $request, int $id): Response
    {
        $collection = $this->requireCollection($id);
        $this->requireToken($request, 'association_collections_export' . $id);
        if (!$this->collections->export($collection, $this->actor())) {
            $this->flashAll($this->collections->exportRefusals($collection));
        }

        return $this->redirectToRoute('app_admin_association_collections_show', ['id' => $id]);
    }

    #[Route('/{id}/download', name: 'app_admin_association_collections_download', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function download(int $id): Response
    {
        $collection = $this->requireCollection($id);
        $file = $collection->getFile();
        if ($file === null) {
            throw $this->createNotFoundException('The collection has not been exported.');
        }

        return new Response($file, Response::HTTP_OK, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, sprintf('%s.xml', (string) $collection->getMessageId())),
        ]);
    }

    #[Route('/{id}/booked', name: 'app_admin_association_collections_booked', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function booked(Request $request, int $id): Response
    {
        $collection = $this->requireCollection($id);
        $this->requireToken($request, 'association_collections_booked' . $id);
        $this->collections->confirmBooked($collection, $this->actor());

        return $this->redirectToRoute('app_admin_association_collections_show', ['id' => $id]);
    }

    #[Route('/{id}/delete', name: 'app_admin_association_collections_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function delete(Request $request, int $id): Response
    {
        $collection = $this->requireCollection($id);
        $this->requireToken($request, 'association_collections_delete' . $id);
        $this->collections->delete($collection, $this->actor());

        return $this->redirectToRoute('app_admin_association_collections');
    }

    #[Route(
        '/{id}/debits/{debit}/remove',
        name: 'app_admin_association_collections_debit_remove',
        requirements: ['id' => '\d+', 'debit' => '\d+'],
        methods: ['POST'],
    )]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function removeDebit(Request $request, int $id, int $debit): Response
    {
        $entry = $this->requireDebit($id, $debit);
        $this->requireToken($request, 'association_collections_debit_remove' . $debit);
        $this->collections->removeDebit($entry, $this->actor());

        return $this->redirectToRoute('app_admin_association_collections_show', ['id' => $id]);
    }

    #[Route(
        '/{id}/debits/{debit}/return',
        name: 'app_admin_association_collections_debit_return',
        requirements: ['id' => '\d+', 'debit' => '\d+'],
        methods: ['POST'],
    )]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function returnDebit(Request $request, int $id, int $debit): Response
    {
        $entry = $this->requireDebit($id, $debit);
        $this->requireToken($request, 'association_collections_debit_return' . $debit);
        $reason = strtoupper(trim((string) $request->request->get('reason')));
        if ($entry->getCollection()->isExported() && preg_match('/^[A-Z0-9]{4}$/', $reason) === 1) {
            $this->bank->recordReturn($entry, $reason, $this->actor());
            $fee = (int) round((float) str_replace(',', '.', (string) $request->request->get('fee')) * 100);
            if ($fee > 0) {
                $this->bank->chargeReturnFee($entry, $fee, $this->actor());
            }
        } else {
            $this->addFlash('error', 'association_admin_collections.flash_return_code');
        }

        return $this->redirectToRoute('app_admin_association_collections_show', ['id' => $id]);
    }

    private function top(Collection $collection, CollectionState $state): AdminTop
    {
        $id = (int) $collection->getId();
        $title = $this->translator->trans('association_admin_collections.title_collection', ['%date%' => $collection->getDueOn()->format('Y-m-d')]);
        $info = [
            $this->heading($title),
            $this->tagInfo($state->tagVariant(), $state->label()),
        ];
        $actions = [];
        if ($this->isGranted(RegisterChecker::FINANCE_ATTRIBUTE)) {
            if (!$collection->isExported()) {
                $actions[] = new AdminTopActionForm(
                    label: $this->translator->trans('association_admin_collections.button_notify'),
                    target: $this->generateUrl('app_admin_association_collections_notify', ['id' => $id]),
                    csrfTokenId: 'association_collections_notify' . $id,
                    icon: 'envelope',
                );
                $actions[] = new AdminTopActionForm(
                    label: $this->translator->trans('association_admin_collections.button_export'),
                    target: $this->generateUrl('app_admin_association_collections_export', ['id' => $id]),
                    csrfTokenId: 'association_collections_export' . $id,
                    icon: 'file-export',
                    confirm: $this->translator->trans('association_admin_collections.confirm_export'),
                );
                $actions[] = new AdminTopActionForm(
                    label: $this->translator->trans('global.button_delete'),
                    target: $this->generateUrl('app_admin_association_collections_delete', ['id' => $id]),
                    csrfTokenId: 'association_collections_delete' . $id,
                    icon: 'trash',
                    variant: 'is-danger',
                    confirm: $this->translator->trans('association_admin_collections.confirm_delete'),
                );
            } else {
                $actions[] = new AdminTopActionButton(
                    label: $this->translator->trans('association_admin_collections.button_download'),
                    target: $this->generateUrl('app_admin_association_collections_download', ['id' => $id]),
                    icon: 'download',
                );
                if ($collection->getBookedOn() === null) {
                    $actions[] = new AdminTopActionForm(
                        label: $this->translator->trans('association_admin_collections.button_booked'),
                        target: $this->generateUrl('app_admin_association_collections_booked', ['id' => $id]),
                        csrfTokenId: 'association_collections_booked' . $id,
                        icon: 'check',
                        variant: 'is-warning',
                        confirm: $this->translator->trans('association_admin_collections.confirm_booked'),
                    );
                }
            }
        }
        $actions[] = $this->back('app_admin_association_collections');

        return new AdminTop(info: $info, actions: $actions);
    }

    private function requireCollection(int $id): Collection
    {
        $collection = $this->collections->find($this->organization(), $id);
        if ($collection === null) {
            throw $this->createNotFoundException('Collection not found in the current association.');
        }

        return $collection;
    }

    private function requireDebit(int $id, int $debit): Debit
    {
        $entry = $this->collections->findDebit($this->requireCollection($id), $debit);
        if ($entry === null) {
            throw $this->createNotFoundException('Debit not found in this collection.');
        }

        return $entry;
    }
}
