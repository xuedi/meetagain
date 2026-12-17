<?php declare(strict_types=1);

namespace Plugin\Association\Controller\Admin;

use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\Actions\AdminTopActionButton;
use App\Admin\Top\Actions\AdminTopActionDropdown;
use App\Admin\Top\Actions\AdminTopActionDropdownOption;
use App\Admin\Top\AdminTop;
use App\Admin\Top\Infos\AdminTopInfoHtml;
use DateTimeImmutable;
use Plugin\Association\Entity\Charge;
use Plugin\Association\Entity\ChargeKind;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\MoneyAccount;
use Plugin\Association\Entity\NoticeKind;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Service\BooksService;
use Plugin\Association\Service\ChargeService;
use Plugin\Association\Service\ChartService;
use Plugin\Association\Service\CollectionService;
use Plugin\Association\Service\NoticeService;
use Plugin\Association\Service\OrganizationService;
use Plugin\Association\Service\RegisterService;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Constraints\Positive;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/association/charges')]
#[IsGranted(RegisterChecker::FINANCE_READ_ATTRIBUTE)]
final class ChargeController extends AbstractFinanceController implements AdminNavigationInterface, AdminTabsInterface
{
    public const string VIEW_ALL = 'all';

    public function __construct(
        TranslatorInterface $translator,
        OrganizationService $organizations,
        private readonly ChargeService $ledger,
        private readonly NoticeService $notices,
        private readonly RegisterService $register,
        private readonly CollectionService $collections,
        private readonly BooksService $books,
        private readonly ChartService $chart,
    ) {
        parent::__construct($translator, 'charges', $organizations);
    }

    #[Route('', name: 'app_admin_association_charges', methods: ['GET'])]
    public function list(Request $request): Response
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return $this->redirectToRoute('app_admin_association_organization');
        }

        $showAll = $request->query->get('view') === self::VIEW_ALL;
        $all = $this->ledger->all($organization);
        $rows = [];
        $openTotal = 0;
        $outstanding = 0;
        foreach ($all as $row) {
            $isOutstanding = $row['state']->isOutstanding();
            $openTotal += $isOutstanding ? $row['open'] : 0;
            $outstanding += $isOutstanding ? 1 : 0;
            if ($showAll || $isOutstanding) {
                $rows[] = $row;
            }
        }
        $letters =
            count($this->notices->unsentLetters($organization, NoticeKind::Dues))
            + count($this->notices->unsentLetters($organization, NoticeKind::PreNotification))
            + count($this->notices->unsentLetters($organization, NoticeKind::Reminder));

        $info = [new AdminTopInfoHtml($this->summary(count($all), 'association_admin_charges.summary_total'))];
        $info[] = new AdminTopInfoHtml(
            $outstanding > 0
                ? $this->tag('is-warning', $this->translator->trans('association_admin_charges.tag_open', ['%count%' => $outstanding]))
                : $this->tag('is-success', $this->translator->trans('association_admin_charges.tag_all_paid')),
        );
        $actions = [];
        if ($this->isGranted(RegisterChecker::FINANCE_ATTRIBUTE)) {
            $actions[] = new AdminTopActionButton(
                label: $this->translator->trans('association_admin_charges.button_new'),
                target: $this->generateUrl('app_admin_association_charges_new'),
                icon: 'plus',
            );
        }
        if ($letters > 0) {
            $actions[] = new AdminTopActionButton(
                label: $this->translator->trans('association_admin_charges.button_letters', ['%count%' => $letters]),
                target: $this->generateUrl('app_admin_association_charges_letters'),
                icon: 'print',
                variant: 'is-warning',
            );
        }
        $viewLabel = $this->translator->trans($showAll ? 'association_admin_charges.view_all' : 'association_admin_charges.view_open');
        $actions[] = new AdminTopActionDropdown(
            label: $this->translator->trans('association_admin_charges.view_filter_label', ['%view%' => $viewLabel]),
            options: [
                new AdminTopActionDropdownOption(
                    label: $this->translator->trans('association_admin_charges.view_open'),
                    target: $this->generateUrl('app_admin_association_charges'),
                    isActive: !$showAll,
                ),
                new AdminTopActionDropdownOption(
                    label: $this->translator->trans('association_admin_charges.view_all'),
                    target: $this->generateUrl('app_admin_association_charges', ['view' => self::VIEW_ALL]),
                    isActive: $showAll,
                ),
            ],
        );

        return $this->render('@Association/admin/charges/list.html.twig', [
            'active' => $this->active(),
            'rows' => $rows,
            'openTotal' => $openTotal,
            'currency' => $organization->getCurrency(),
            'adminTabs' => $this->getTabs(),
            'adminTop' => new AdminTop(info: $info, actions: $actions),
        ]);
    }

    #[Route('/new', name: 'app_admin_association_charges_new', methods: ['GET', 'POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function new(Request $request): Response
    {
        $organization = $this->organization();
        $form = $this
            ->createFormBuilder(['member' => null, 'amount' => null, 'description' => '', 'dueOn' => $this->ledger->today()->modify('+14 days')])
            ->add('member', EntityType::class, [
                'label' => 'association_admin_charges.field_member',
                'help' => 'association_admin_charges.help_member',
                'class' => Member::class,
                'choice_translation_domain' => false,
                'choices' => $this->register->current($organization),
                'choice_label' => static fn(Member $member): string => sprintf('%d - %s', $member->getMemberNumber(), $member->getDisplayName()),
                'placeholder' => '',
                'constraints' => [new NotNull()],
            ])
            ->add('amount', MoneyType::class, [
                ...$this->moneyOptions($organization, 'association_admin_charges.field_amount'),
                'constraints' => [new NotNull(), new Positive()],
            ])
            ->add('description', TextType::class, [
                'label' => 'association_admin_charges.field_description',
                'constraints' => [new NotBlank(), new Length(max: 140)],
            ])
            ->add('dueOn', DateType::class, $this->dateOptions('association_admin_charges.field_due_on'))
            ->getForm();
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{member: Member, amount: int, description: string, dueOn: DateTimeImmutable} $data */
            $data = $form->getData();
            $charge = $this->ledger->createManual($data['member'], ChargeKind::Manual, $data['amount'], $data['description'], $data['dueOn'], $this->actor());

            return $this->redirectToRoute('app_admin_association_charges_show', ['id' => $charge->getId()]);
        }

        return $this->render('@Association/admin/charges/new.html.twig', [
            'active' => $this->active(),
            'form' => $form,
            'adminTabs' => $this->getTabs(),
            'adminTop' => $this->formTop('association_admin_charges.title_new', $this->back('app_admin_association_charges')),
        ]);
    }

    #[Route('/{id}', name: 'app_admin_association_charges_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id): Response
    {
        $charge = $this->requireCharge($id);

        return $this->showPage($charge, $this->creditForm($charge), $this->paymentForm($charge));
    }

    #[Route('/{id}/credit', name: 'app_admin_association_charges_credit', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function credit(Request $request, int $id): Response
    {
        $charge = $this->requireCharge($id);
        $form = $this->creditForm($charge);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{amount: int, reason: string} $data */
            $data = $form->getData();
            $violations = $this->ledger->creditViolations($charge, $data['amount']);
            $this->addErrors($form, $violations);
            if ($violations === []) {
                $this->ledger->credit($charge, $data['amount'], $data['reason'], $this->actor());

                return $this->redirectToRoute('app_admin_association_charges_show', ['id' => $id]);
            }
        }

        return $this->showPage($charge, $form, $this->paymentForm($charge), Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    #[Route('/{id}/payment', name: 'app_admin_association_charges_payment', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function payment(Request $request, int $id): Response
    {
        $charge = $this->requireCharge($id);
        $form = $this->paymentForm($charge);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{amount: int, bookedOn: DateTimeImmutable, note: ?string, account: ?MoneyAccount} $data */
            $data = $form->getData();
            $violations = $this->ledger->paymentViolations($charge, $data['amount']);
            if ($data['account'] !== null) {
                $violations = [
                    ...$violations,
                    ...$this->books->bookingViolations($charge->getOrganization(), $data['account'], $data['bookedOn'], $data['amount'], null, null),
                ];
            }
            $this->addErrors($form, $violations);
            if ($violations === []) {
                $allocation = $this->ledger->receiveByHand($charge, $data['amount'], $data['bookedOn'], $data['note'], $this->actor());
                if ($data['account'] !== null) {
                    $this->books->bookAllocation($allocation, $data['account'], $this->actor());
                }

                return $this->redirectToRoute('app_admin_association_charges_show', ['id' => $id]);
            }
        }

        return $this->showPage($charge, $this->creditForm($charge), $form, Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    #[Route('/letters', name: 'app_admin_association_charges_letters', methods: ['GET'])]
    public function letters(): Response
    {
        $organization = $this->organization();
        $letters = [];
        foreach (NoticeKind::cases() as $kind) {
            foreach ($this->notices->unsentLetters($organization, $kind) as $notice) {
                $letters[] = $notice;
            }
        }

        return $this->render('@Association/admin/charges/letters.html.twig', [
            'organization' => $organization,
            'letters' => $letters,
            'account' => $this->notices->accountLine($organization),
            'today' => $this->ledger->today(),
        ]);
    }

    #[Route('/notices/{id}/sent', name: 'app_admin_association_charges_notice_sent', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function noticeSent(Request $request, int $id): Response
    {
        $notice = $this->notices->find($this->organization(), $id);
        if ($notice === null) {
            throw $this->createNotFoundException('Notice not found in the current association.');
        }
        $this->requireToken($request, 'association_charges_notice_sent' . $id);
        $this->notices->markSent($notice, $this->ledger->today(), $this->actor());

        return $this->redirectToRoute('app_admin_association_charges_letters');
    }

    private function showPage(Charge $charge, FormInterface $creditForm, FormInterface $paymentForm, int $status = Response::HTTP_OK): Response
    {
        $row = $this->ledger->rows($charge->getOrganization(), [$charge])[0];
        $info = [
            $this->heading($charge->getReference()),
            $this->tagInfo($row['state']->tagVariant(), $row['state']->label()),
        ];

        return $this->render(
            '@Association/admin/charges/show.html.twig',
            [
                'active' => $this->active(),
                'charge' => $charge,
                'open' => $row['open'],
                'state' => $row['state'],
                'debits' => $this->collections->debitsOf($charge),
                'creditForm' => $creditForm,
                'paymentForm' => $paymentForm,
                'adminTabs' => $this->getTabs(),
                'adminTop' => new AdminTop(info: $info, actions: [$this->back('app_admin_association_charges')]),
            ],
            new Response(status: $status),
        );
    }

    private function creditForm(Charge $charge): FormInterface
    {
        return $this
            ->createFormBuilder(['amount' => max(0, $this->ledger->openOf($charge)), 'reason' => ''], [
                'action' => $this->generateUrl('app_admin_association_charges_credit', ['id' => $charge->getId()]),
            ])
            ->add('amount', MoneyType::class, [
                ...$this->moneyOptions($charge->getOrganization(), 'association_admin_charges.field_credit_amount'),
                'constraints' => [new NotNull(), new Positive()],
            ])
            ->add('reason', TextType::class, [
                'label' => 'association_admin_charges.field_reason',
                'constraints' => [new NotBlank(), new Length(max: 140)],
            ])
            ->getForm();
    }

    private function paymentForm(Charge $charge): FormInterface
    {
        return $this
            ->createFormBuilder([
                'amount' => max(0, $this->ledger->openOf($charge)),
                'bookedOn' => $this->ledger->today(),
                'note' => null,
                'account' => $this->chart->mainCash($charge->getOrganization()),
            ], [
                'action' => $this->generateUrl('app_admin_association_charges_payment', ['id' => $charge->getId()]),
            ])
            ->add('amount', MoneyType::class, [
                ...$this->moneyOptions($charge->getOrganization(), 'association_admin_charges.field_payment_amount'),
                'constraints' => [new NotNull(), new Positive()],
            ])
            ->add('bookedOn', DateType::class, $this->dateOptions('association_admin_charges.field_booked_on'))
            ->add('note', TextType::class, [
                'label' => 'association_admin_charges.field_note',
                'required' => false,
                'constraints' => [new Length(max: 191)],
            ])
            ->add('account', EntityType::class, [
                'label' => 'association_admin_charges.field_cash_account',
                'help' => 'association_admin_charges.help_cash_account',
                'class' => MoneyAccount::class,
                'choice_translation_domain' => false,
                'choices' => $this->chart->cashAccounts($charge->getOrganization()),
                'choice_label' => static fn(MoneyAccount $account): string => $account->getName(),
                'required' => false,
                'placeholder' => 'association_admin_charges.field_cash_account_none',
            ])
            ->getForm();
    }

    private function requireCharge(int $id): Charge
    {
        $charge = $this->ledger->find($this->organization(), $id);
        if ($charge === null) {
            throw $this->createNotFoundException('Charge not found in the current association.');
        }

        return $charge;
    }
}
