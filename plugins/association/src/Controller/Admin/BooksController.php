<?php declare(strict_types=1);

namespace Plugin\Association\Controller\Admin;

use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\Actions\AdminTopActionButton;
use App\Admin\Top\AdminTop;
use App\Admin\Top\Infos\AdminTopInfoHtml;
use DateTimeImmutable;
use Plugin\Association\Entity\BankEntry;
use Plugin\Association\Entity\Booking;
use Plugin\Association\Entity\Category;
use Plugin\Association\Entity\MoneyAccount;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Service\BooksService;
use Plugin\Association\Service\ChartService;
use Plugin\Association\Service\OrganizationService;
use Plugin\Association\Service\VoucherService;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Constraints\Positive;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/association/books')]
#[IsGranted(RegisterChecker::FINANCE_READ_ATTRIBUTE)]
final class BooksController extends AbstractFinanceController implements AdminNavigationInterface, AdminTabsInterface
{
    private const int SPLIT_ROWS = 5;

    public function __construct(
        TranslatorInterface $translator,
        OrganizationService $organizations,
        private readonly BooksService $books,
        private readonly ChartService $chart,
        private readonly VoucherService $vouchers,
    ) {
        parent::__construct($translator, 'books', $organizations);
    }

    #[Route('', name: 'app_admin_association_books', methods: ['GET'])]
    public function list(Request $request): Response
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return $this->redirectToRoute('app_admin_association_organization');
        }
        $this->chart->setUp($organization);
        $year = $this->chart->fiscalYear($organization, $this->books->today());
        $from = $this->date($request->query->getString('from')) ?? $year->start;
        $through = $this->date($request->query->getString('through')) ?? $year->end;
        $account = $this->chart->findAccount($organization, (int) $request->query->get('account'));
        $category = $this->chart->findCategory($organization, (int) $request->query->get('category'));
        $sphere = $request->query->getString('sphere');
        $sphere = in_array($sphere, $this->chart->spheres($organization), true) ? $sphere : null;
        $bookings = $this->books->list($organization, $from, $through, $account, $category, $sphere);
        $ids = array_map(static fn(Booking $booking): int => (int) $booking->getId(), $bookings);
        $balances = [];
        foreach ($this->chart->accounts($organization) as $moneyAccount) {
            $balances[] = ['account' => $moneyAccount, 'balance' => $this->books->balanceThrough($moneyAccount, $this->books->today())];
        }
        $unbooked = count($this->books->unbookedEntries($organization));

        $actions = [];
        if ($this->isGranted(RegisterChecker::FINANCE_ATTRIBUTE)) {
            $actions[] = new AdminTopActionButton(
                label: $this->translator->trans('association_admin_books.button_new'),
                target: $this->generateUrl('app_admin_association_books_new'),
                icon: 'plus',
            );
            $actions[] = new AdminTopActionButton(
                label: $this->translator->trans('association_admin_books.button_transfer'),
                target: $this->generateUrl('app_admin_association_books_transfer'),
                icon: 'right-left',
            );
        }
        $info = [new AdminTopInfoHtml($this->summary(count($bookings), 'association_admin_books.summary_bookings'))];
        if ($unbooked > 0) {
            $info[] = $this->tagInfo('is-warning', 'association_admin_books.tag_unbooked', ['%count%' => $unbooked]);
        }
        $closedThrough = $organization->getBooksClosedThrough();
        if ($closedThrough !== null) {
            $info[] = $this->tagInfo('is-light', 'association_admin_books.tag_closed_through', ['%date%' => $closedThrough->format('Y-m-d')]);
        }

        return $this->render('@Association/admin/books/list.html.twig', [
            'active' => $this->active(),
            'bookings' => $bookings,
            'voucherCounts' => $this->vouchers->counts($ids),
            'balances' => $balances,
            'accounts' => $this->chart->accounts($organization),
            'categories' => $this->chart->categories($organization),
            'spheres' => $this->chart->spheres($organization),
            'filter' => ['from' => $from, 'through' => $through, 'account' => $account, 'category' => $category, 'sphere' => $sphere],
            'unbooked' => $unbooked,
            'organization' => $organization,
            'adminTabs' => $this->getTabs(),
            'adminTop' => new AdminTop(info: $info, actions: $actions),
        ]);
    }

    #[Route('/new', name: 'app_admin_association_books_new', methods: ['GET', 'POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function new(Request $request): Response
    {
        $organization = $this->organization();
        $this->chart->setUp($organization);
        $defaults = [
            'account' => $this->chart->mainCash($organization),
            'bookedOn' => $this->books->today(),
            'category' => null,
            'sphere' => null,
            'amount' => null,
            'text' => '',
            'counterparty' => null,
        ];
        $form = $this->bookingForm($organization, $defaults, true, true);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{account: MoneyAccount, bookedOn: DateTimeImmutable, category: Category, sphere: ?string, amount: int, text: string, counterparty: ?string} $data */
            $data = $form->getData();
            $amount = $data['category']->isIncome() ? $data['amount'] : -$data['amount'];
            $violations = $this->books->bookingViolations($organization, $data['account'], $data['bookedOn'], $amount, $data['category'], $data['sphere']);
            $this->addErrors($form, $violations);
            if ($violations === []) {
                $booking = $this->books->book(
                    $organization,
                    $data['account'],
                    $data['bookedOn'],
                    $amount,
                    $data['category'],
                    $data['sphere'],
                    $data['text'],
                    $data['counterparty'],
                    $this->actor(),
                );

                return $this->redirectToRoute('app_admin_association_books_show', ['id' => $booking->getId()]);
            }
        }

        return $this->render('@Association/admin/books/form.html.twig', [
            'active' => $this->active(),
            'form' => $form,
            'adminTabs' => $this->getTabs(),
            'adminTop' => $this->formTop('association_admin_books.title_new', $this->back('app_admin_association_books')),
        ]);
    }

    #[Route('/transfer', name: 'app_admin_association_books_transfer', methods: ['GET', 'POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function transfer(Request $request): Response
    {
        $organization = $this->organization();
        $this->chart->setUp($organization);
        $accounts = $this->chart->openAccounts($organization);
        $form = $this
            ->createFormBuilder(['from' => null, 'to' => null, 'day' => $this->books->today(), 'amount' => null, 'text' => ''])
            ->add('from', EntityType::class, $this->accountOptions($accounts, 'association_admin_books.field_from'))
            ->add('to', EntityType::class, $this->accountOptions($accounts, 'association_admin_books.field_to'))
            ->add('day', DateType::class, $this->dateOptions('association_admin_books.field_booked_on'))
            ->add('amount', MoneyType::class, [
                ...$this->moneyOptions($organization, 'association_admin_books.field_amount'),
                'constraints' => [new NotNull(), new Positive()],
            ])
            ->add('text', TextType::class, ['label' => 'association_admin_books.field_text', 'constraints' => [new NotBlank(), new Length(max: 191)]])
            ->getForm();
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{from: MoneyAccount, to: MoneyAccount, day: DateTimeImmutable, amount: int, text: string} $data */
            $data = $form->getData();
            $violations = $this->books->transferViolations($organization, $data['from'], $data['to'], $data['day'], $data['amount']);
            $this->addErrors($form, $violations);
            if ($violations === []) {
                [$out] = $this->books->transfer($organization, $data['from'], $data['to'], $data['day'], $data['amount'], $data['text'], $this->actor());

                return $this->redirectToRoute('app_admin_association_books_show', ['id' => $out->getId()]);
            }
        }

        return $this->render('@Association/admin/books/form.html.twig', [
            'active' => $this->active(),
            'form' => $form,
            'adminTabs' => $this->getTabs(),
            'adminTop' => $this->formTop('association_admin_books.title_transfer', $this->back('app_admin_association_books')),
        ]);
    }

    #[Route('/{id}', name: 'app_admin_association_books_show', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function show(Request $request, int $id): Response
    {
        $organization = $this->organization();
        $booking = $this->requireBooking($organization, $id);
        $form = null;
        if ($this->books->isEditable($booking)) {
            $amountEditable = $this->books->isAmountEditable($booking);
            $before = $booking->snapshot();
            $form = $this->bookingForm(
                $organization,
                [
                    'account' => $booking->getAccount(),
                    'bookedOn' => $booking->getBookedOn(),
                    'category' => $booking->getCategory(),
                    'sphere' => $booking->getSphere(),
                    'amount' => abs($booking->getAmount()),
                    'text' => $booking->getText(),
                    'counterparty' => $booking->getCounterparty(),
                ],
                $amountEditable,
                !$booking->isTransfer(),
                !$this->mayManageFinances($request),
            );
            $form->handleRequest($request);
            if ($form->isSubmitted() && $form->isValid()) {
                /** @var array{bookedOn?: DateTimeImmutable, category?: ?Category, sphere?: ?string, amount?: int, text: string, counterparty: ?string} $data */
                $data = $form->getData();
                $category = $data['category'] ?? null;
                $day = $amountEditable ? $data['bookedOn'] ?? $booking->getBookedOn() : $booking->getBookedOn();
                $amount = $booking->getAmount();
                if ($amountEditable && $category !== null && isset($data['amount'])) {
                    $amount = $category->isIncome() ? $data['amount'] : -$data['amount'];
                }
                $violations = $this->books->bookingViolations(
                    $organization,
                    $booking->getAccount(),
                    $day,
                    $amount,
                    $category,
                    $data['sphere'] ?? null,
                    $booking,
                );
                $this->addErrors($form, $violations);
                if ($violations === []) {
                    if (!$booking->isTransfer() && $category !== null) {
                        $booking->classify($category, $data['sphere'] ?? null);
                    }
                    $booking->setBookedOn($day);
                    $booking->setAmount($amount);
                    $booking->setText($data['text']);
                    $booking->setCounterparty($data['counterparty']);
                    $this->books->saveEdit($booking, $before, $this->actor());

                    return $this->redirectToRoute('app_admin_association_books_show', ['id' => $id]);
                }
            }
        }

        $top = new AdminTop(info: [$this->heading($booking->getVoucherNumber(), $booking->getText())], actions: [$this->back('app_admin_association_books')]);

        return $this->render('@Association/admin/books/show.html.twig', [
            'active' => $this->active(),
            'booking' => $booking,
            'form' => $form,
            'closed' => $this->books->isClosed($booking),
            'reversal' => $this->books->reversalOf($booking),
            'revisions' => $this->books->revisionsOf($booking),
            'vouchers' => $this->vouchers->of($booking),
            'mayReverse' => $this->books->reversalViolations($booking) === [],
            'maxMegabytes' => intdiv(VoucherService::MAX_BYTES, 1_048_576),
            'adminTabs' => $this->getTabs(),
            'adminTop' => $top,
        ]);
    }

    #[Route('/{id}/reverse', name: 'app_admin_association_books_reverse', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function reverse(Request $request, int $id): Response
    {
        $booking = $this->requireBooking($this->organization(), $id);
        $this->requireToken($request, 'association_books_reverse' . $id);
        $violations = $this->books->reversalViolations($booking);
        if ($violations !== []) {
            $this->flashAll($violations);

            return $this->redirectToRoute('app_admin_association_books_show', ['id' => $id]);
        }
        $reversal = $this->books->reverse($booking, $this->actor());

        return $this->redirectToRoute('app_admin_association_books_show', ['id' => $reversal->getId()]);
    }

    #[Route('/{id}/vouchers', name: 'app_admin_association_books_voucher_add', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function addVoucher(Request $request, int $id): Response
    {
        $booking = $this->requireBooking($this->organization(), $id);
        $this->requireToken($request, 'association_books_voucher' . $id);
        $file = $request->files->get('voucher');
        if (!$file instanceof UploadedFile || !$file->isValid()) {
            $this->addFlash('error', 'association_admin_books.flash_no_file');

            return $this->redirectToRoute('app_admin_association_books_show', ['id' => $id]);
        }
        $contents = (string) file_get_contents($file->getPathname());
        $violations = $this->vouchers->violations($contents);
        if ($violations === []) {
            $this->vouchers->attach($booking, $file->getClientOriginalName(), $contents, $this->actor());
        }
        $this->flashAll($violations);

        return $this->redirectToRoute('app_admin_association_books_show', ['id' => $id]);
    }

    #[Route('/vouchers/{id}', name: 'app_admin_association_books_voucher', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function voucher(int $id): Response
    {
        $voucher = $this->vouchers->find($this->organization(), $id);
        $contents = $voucher === null ? null : $this->vouchers->contents($voucher);
        if ($voucher === null || $contents === null) {
            throw $this->createNotFoundException('Voucher not found in the current association.');
        }
        $response = new Response($contents);
        $response->headers->set('Content-Type', $voucher->getMimeType());
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            $voucher->getFileName(),
            (string) preg_replace('/[^A-Za-z0-9._-]/', '_', $voucher->getFileName()),
        ));

        return $response;
    }

    #[Route('/vouchers/{id}/delete', name: 'app_admin_association_books_voucher_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function deleteVoucher(Request $request, int $id): Response
    {
        $voucher = $this->vouchers->find($this->organization(), $id);
        if ($voucher === null) {
            throw $this->createNotFoundException('Voucher not found in the current association.');
        }
        $this->requireToken($request, 'association_books_voucher_delete' . $id);
        $bookingId = $voucher->getBooking()->getId();
        if (!$this->vouchers->remove($voucher, $this->actor())) {
            $this->addFlash('error', 'association_admin_books.flash_voucher_closed');
        }

        return $this->redirectToRoute('app_admin_association_books_show', ['id' => $bookingId]);
    }

    #[Route('/bank', name: 'app_admin_association_books_bank', methods: ['GET'])]
    public function bank(): Response
    {
        $organization = $this->organization();
        $this->chart->setUp($organization);
        $sums = $this->books->bookedSums($organization);
        $rows = [];
        foreach ($this->books->unbookedEntries($organization) as $entry) {
            $rows[] = ['entry' => $entry, 'open' => $this->books->openAmountOf($entry, $sums), 'proposals' => $this->books->proposals($entry)];
        }
        $actions = [$this->back('app_admin_association_books')];

        return $this->render('@Association/admin/books/bank.html.twig', [
            'active' => $this->active(),
            'rows' => $rows,
            'currency' => $organization->getCurrency(),
            'adminTabs' => $this->getTabs(),
            'adminTop' => new AdminTop(info: [new AdminTopInfoHtml($this->summary(
                count($rows),
                'association_admin_books.summary_unbooked',
            ))], actions: $actions),
        ]);
    }

    #[Route('/bank/proposals', name: 'app_admin_association_books_bank_proposals', methods: ['POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function bookProposals(Request $request): Response
    {
        $this->requireToken($request, 'association_books_bank_proposals');
        $count = $this->books->bookAllProposals($this->organization(), $this->actor());
        $this->addFlash('success', $this->translator->trans('association_admin_books.flash_proposals_booked', ['%count%' => $count]));

        return $this->redirectToRoute('app_admin_association_books_bank');
    }

    #[Route('/bank/{id}', name: 'app_admin_association_books_bank_entry', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function bankEntry(Request $request, int $id): Response
    {
        $organization = $this->organization();
        $entry = $this->books->findEntry($organization, $id);
        if (!$entry instanceof BankEntry) {
            throw $this->createNotFoundException('Bank entry not found in the current association.');
        }
        $bank = $this->chart->bankAccount($organization);
        $open = $this->books->openAmountOf($entry);
        $proposals = $this->books->proposals($entry);
        $errors = [];
        $submitted = [];
        if ($request->isMethod('POST') && $this->mayManageFinances($request) && $bank !== null) {
            $this->requireToken($request, 'association_books_bank_entry' . $id);
            if ($request->request->getString('mode') === 'transfer') {
                $target = $this->chart->findAccount($organization, $request->request->getInt('cash'));
                [$from, $to] = $open < 0 ? [$bank, $target] : [$target, $bank];
                $errors =
                    $target === null || $target->isBank() || $from === null || $to === null
                        ? [new TranslatableMessage('association_admin_books.violation_account')]
                        : $this->books->transferViolations($organization, $from, $to, $entry->getBookedOn(), abs($open));
                if ($errors === [] && $from !== null && $to !== null) {
                    $this->books->transfer(
                        $organization,
                        $from,
                        $to,
                        $entry->getBookedOn(),
                        abs($open),
                        $this->books->entryText($entry),
                        $this->actor(),
                        $entry,
                    );

                    return $this->redirectToRoute('app_admin_association_books_bank');
                }
            } else {
                $rows = $this->splitRows($organization, $request, $open);
                $errors = $this->books->entryViolations($entry, $bank, $rows);
                $submitted = $request->request->all('rows');
                if ($errors === []) {
                    $this->books->bookEntry($entry, $bank, $rows, $this->actor());

                    return $this->redirectToRoute('app_admin_association_books_bank');
                }
            }
        }

        return $this->render('@Association/admin/books/bank_entry.html.twig', [
            'active' => $this->active(),
            'entry' => $entry,
            'open' => $open,
            'proposals' => $proposals,
            'bookings' => $this->books->bookingsOf($entry),
            'categories' => $this->chart->activeCategories($organization),
            'spheres' => $this->chart->spheres($organization),
            'cashAccounts' => $this->chart->cashAccounts($organization),
            'splitRows' => self::SPLIT_ROWS,
            'errors' => $errors,
            'submitted' => $submitted,
            'defaultText' => $this->books->entryText($entry),
            'adminTabs' => $this->getTabs(),
            'adminTop' => new AdminTop(info: [$this->heading(
                (string) $entry->getCounterpartyName(),
                $entry->getBookedOn()->format('Y-m-d'),
            )], actions: [$this->back('app_admin_association_books_bank')]),
        ]);
    }

    /**
     * @return list<array{category: Category, sphere: ?string, amount: int, text: string}>
     */
    private function splitRows(Organization $organization, Request $request, int $open): array
    {
        $rows = [];
        $sign = $open < 0 ? -1 : 1;
        foreach ($request->request->all('rows') as $row) {
            if (!is_array($row)) {
                continue;
            }
            $category = $this->chart->findCategory($organization, (int) ($row['category'] ?? 0));
            $value = trim(str_replace(',', '.', (string) ($row['amount'] ?? '')));
            if ($category === null || $value === '' || !is_numeric($value)) {
                continue;
            }
            $sphere = (string) ($row['sphere'] ?? '');
            $rows[] = [
                'category' => $category,
                'sphere' => $sphere === '' ? null : $sphere,
                'amount' => $sign * (int) round(abs((float) $value) * 100),
                'text' => trim((string) ($row['text'] ?? '')),
            ];
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $defaults
     */
    private function bookingForm(Organization $organization, array $defaults, bool $amountEditable, bool $classified, bool $disabled = false): FormInterface
    {
        $builder = $this->createFormBuilder($defaults, ['disabled' => $disabled]);
        if ($amountEditable) {
            $builder->add('account', EntityType::class, [
                ...$this->accountOptions($this->chart->openAccounts($organization), 'association_admin_books.field_account'),
                'disabled' => $defaults['category'] !== null || $disabled,
            ])->add('bookedOn', DateType::class, $this->dateOptions('association_admin_books.field_booked_on'));
        }
        if ($classified) {
            $builder->add('category', EntityType::class, [
                'label' => 'association_admin_books.field_category',
                'class' => Category::class,
                'choice_translation_domain' => false,
                'choices' => $this->chart->activeCategories($organization),
                'choice_label' => fn(Category $category): string => sprintf(
                    '%s (%s)',
                    $category->getName(),
                    $this->translator->trans($category->getDirection()->label()),
                ),
                'constraints' => [new NotNull()],
            ])->add('sphere', ChoiceType::class, [
                'label' => 'association_admin_books.field_sphere',
                'help' => 'association_admin_books.help_sphere',
                'choices' => $this->sphereChoices($organization),
                'required' => false,
                'placeholder' => 'association_admin_books.field_sphere_default',
            ]);
        }
        if ($amountEditable && $classified) {
            $builder->add('amount', MoneyType::class, [
                ...$this->moneyOptions($organization, 'association_admin_books.field_amount'),
                'help' => 'association_admin_books.help_amount',
                'constraints' => [new NotNull(), new Positive()],
            ]);
        }

        return $builder
            ->add('text', TextType::class, ['label' => 'association_admin_books.field_text', 'constraints' => [new NotBlank(), new Length(max: 191)]])
            ->add('counterparty', TextType::class, [
                'label' => 'association_admin_books.field_counterparty',
                'required' => false,
                'constraints' => [new Length(max: 140)],
            ])
            ->getForm();
    }

    /**
     * @return array<string, string>
     */
    private function sphereChoices(Organization $organization): array
    {
        $choices = [];
        foreach ($this->chart->spheres($organization) as $sphere) {
            $choices['association_admin_books.sphere_' . $sphere] = $sphere;
        }

        return $choices;
    }

    /**
     * @param list<MoneyAccount> $accounts
     * @return array<string, mixed>
     */
    private function accountOptions(array $accounts, string $label): array
    {
        return [
            'label' => $label,
            'class' => MoneyAccount::class,
            'choices' => $accounts,
            'choice_label' => static fn(MoneyAccount $account): string => $account->getName(),
            'choice_translation_domain' => false,
            'constraints' => [new NotNull()],
        ];
    }

    private function date(string $value): ?DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date === false ? null : $date;
    }

    private function requireBooking(Organization $organization, int $id): Booking
    {
        $booking = $this->books->find($organization, $id);
        if ($booking === null) {
            throw $this->createNotFoundException('Booking not found in the current association.');
        }

        return $booking;
    }
}
