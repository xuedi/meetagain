<?php declare(strict_types=1);

namespace Plugin\Association\Controller\Admin;

use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\Actions\AdminTopActionButton;
use App\Admin\Top\AdminTop;
use App\Admin\Top\Infos\AdminTopInfoHtml;
use DateTimeImmutable;
use Plugin\Association\Entity\Category;
use Plugin\Association\Entity\CategoryDirection;
use Plugin\Association\Entity\MoneyAccount;
use Plugin\Association\Entity\MoneyAccountKind;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Service\BooksService;
use Plugin\Association\Service\CashService;
use Plugin\Association\Service\ChartService;
use Plugin\Association\Service\OrganizationService;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Constraints\PositiveOrZero;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/association/books/accounts')]
#[IsGranted(RegisterChecker::FINANCE_READ_ATTRIBUTE)]
final class AccountController extends AbstractFinanceController implements AdminNavigationInterface, AdminTabsInterface
{
    public function __construct(
        TranslatorInterface $translator,
        OrganizationService $organizations,
        private readonly BooksService $books,
        private readonly ChartService $chart,
        private readonly CashService $cash,
    ) {
        parent::__construct($translator, 'accounts', $organizations);
    }

    #[Route('', name: 'app_admin_association_accounts', methods: ['GET'])]
    public function list(): Response
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return $this->redirectToRoute('app_admin_association_organization');
        }
        $this->chart->setUp($organization);
        $today = $this->books->today();
        $accounts = [];
        foreach ($this->chart->accounts($organization) as $account) {
            $accounts[] = [
                'account' => $account,
                'balance' => $this->books->balanceThrough($account, $today),
                'counts' => $account->isBank() ? [] : $this->cash->countsOf($account),
            ];
        }
        $actions = [];
        if ($this->isGranted(RegisterChecker::FINANCE_ATTRIBUTE)) {
            $actions[] = new AdminTopActionButton(
                label: $this->translator->trans('association_admin_books.button_new_box'),
                target: $this->generateUrl('app_admin_association_accounts_box'),
                icon: 'cash-register',
            );
            $actions[] = new AdminTopActionButton(
                label: $this->translator->trans('association_admin_books.button_new_category'),
                target: $this->generateUrl('app_admin_association_accounts_category_new'),
                icon: 'tag',
            );
        }

        return $this->render('@Association/admin/books/accounts.html.twig', [
            'active' => $this->active(),
            'accounts' => $accounts,
            'categories' => $this->chart->categories($organization),
            'currency' => $organization->getCurrency(),
            'adminTabs' => $this->getTabs(),
            'adminTop' => new AdminTop(info: [new AdminTopInfoHtml($this->summary(
                count($accounts),
                'association_admin_books.summary_accounts',
            ))], actions: $actions),
        ]);
    }

    #[Route('/new/{kind}', name: 'app_admin_association_accounts_new', requirements: ['kind' => 'bank|cash'], methods: ['GET', 'POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function new(Request $request, string $kind): Response
    {
        $organization = $this->organization();

        return $this->accountForm($request, $organization, $this->chart->draftAccount($organization, MoneyAccountKind::from($kind)));
    }

    #[Route('/{id}', name: 'app_admin_association_accounts_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, int $id): Response
    {
        $organization = $this->organization();
        $account = $this->chart->findAccount($organization, $id);
        if ($account === null) {
            throw $this->createNotFoundException('Account not found in the current association.');
        }

        return $this->accountForm($request, $organization, $account);
    }

    #[Route('/categories/new', name: 'app_admin_association_accounts_category_new', methods: ['GET', 'POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function newCategory(Request $request): Response
    {
        $organization = $this->organization();

        return $this->categoryForm($request, $organization, $this->chart->draftCategory($organization));
    }

    #[Route('/categories/{id}', name: 'app_admin_association_accounts_category', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function category(Request $request, int $id): Response
    {
        $organization = $this->organization();
        $category = $this->chart->findCategory($organization, $id);
        if ($category === null) {
            throw $this->createNotFoundException('Category not found in the current association.');
        }

        return $this->categoryForm($request, $organization, $category);
    }

    #[Route('/box', name: 'app_admin_association_accounts_box', methods: ['GET', 'POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function box(Request $request): Response
    {
        $organization = $this->organization();
        $this->chart->setUp($organization);
        $form = $this
            ->createFormBuilder([
                'event' => null,
                'name' => '',
                'source' => $this->chart->mainCash($organization),
                'day' => $this->books->today(),
                'float' => 0,
            ])
            ->add('event', ChoiceType::class, [
                'label' => 'association_admin_books.field_event',
                'choices' => $this->cash->eventChoices($request->getLocale()),
                'choice_translation_domain' => false,
                'constraints' => [new NotNull()],
            ])
            ->add('name', TextType::class, ['label' => 'association_admin_books.field_box_name', 'constraints' => [new NotBlank(), new Length(max: 191)]])
            ->add('source', EntityType::class, [
                'label' => 'association_admin_books.field_float_source',
                'class' => MoneyAccount::class,
                'choice_translation_domain' => false,
                'choices' => $this->chart->openAccounts($organization),
                'choice_label' => static fn(MoneyAccount $account): string => $account->getName(),
                'required' => false,
            ])
            ->add('day', DateType::class, $this->dateOptions('association_admin_books.field_booked_on'))
            ->add('float', MoneyType::class, [
                ...$this->moneyOptions($organization, 'association_admin_books.field_float'),
                'constraints' => [new NotNull(), new PositiveOrZero()],
            ])
            ->getForm();
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{event: int, name: string, source: ?MoneyAccount, day: DateTimeImmutable, float: int} $data */
            $data = $form->getData();
            $event = $this->cash->findEvent($request->getLocale(), (int) $data['event']);
            $violations = $event === null
                ? [new TranslatableMessage('association_admin_books.violation_event')]
                : $this->cash->openViolations($organization, $data['source'], $data['day'], $data['float']);
            $this->addErrors($form, $violations);
            if ($violations === [] && $event !== null) {
                $this->cash->openBox($organization, $event, $data['name'], $data['source'], $data['day'], $data['float'], $this->actor());

                return $this->redirectToRoute('app_admin_association_accounts');
            }
        }

        return $this->render('@Association/admin/books/form.html.twig', [
            'active' => $this->active(),
            'form' => $form,
            'adminTabs' => $this->getTabs(),
            'adminTop' => $this->formTop('association_admin_books.title_new_box', $this->back('app_admin_association_accounts')),
        ]);
    }

    #[Route('/{id}/count', name: 'app_admin_association_accounts_count', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function count(Request $request, int $id): Response
    {
        $organization = $this->organization();
        $account = $this->chart->findAccount($organization, $id);
        if ($account === null || $account->isBank()) {
            throw $this->createNotFoundException('Cash account not found in the current association.');
        }
        $closing = $request->query->getBoolean('close') && $account->isEventBox();
        $builder = $this->createFormBuilder([
            'day' => $this->books->today(),
            'countedBy' => (string) $this->actor()?->getName(),
            'witness' => null,
            'target' => $this->chart->mainCash($organization),
        ])->add('day', DateType::class, $this->dateOptions('association_admin_books.field_counted_on'));
        foreach (CashService::DENOMINATIONS as $denomination) {
            $builder->add('d' . $denomination, IntegerType::class, [
                'label' => number_format($denomination / 100, 2, ',', '.'),
                'required' => false,
                'attr' => ['min' => 0],
                'constraints' => [new PositiveOrZero()],
            ]);
        }
        $builder->add('countedBy', TextType::class, [
            'label' => 'association_admin_books.field_counted_by',
            'constraints' => [new NotBlank(), new Length(max: 191)],
        ])->add('witness', TextType::class, ['label' => 'association_admin_books.field_witness', 'required' => false, 'constraints' => [new Length(max: 191)]]);
        if ($closing) {
            $builder->add('target', EntityType::class, [
                'label' => 'association_admin_books.field_takings_target',
                'class' => MoneyAccount::class,
                'choice_translation_domain' => false,
                'choices' => array_values(array_filter($this->chart->openAccounts($organization), static fn(MoneyAccount $other): bool => $other !== $account)),
                'choice_label' => static fn(MoneyAccount $other): string => $other->getName(),
                'constraints' => [new NotNull()],
            ]);
        }
        $form = $builder->getForm();
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array<string, mixed> $data */
            $data = $form->getData();
            /** @var array<int|string, int> $pieces */
            $pieces = [];
            foreach (CashService::DENOMINATIONS as $denomination) {
                $pieces[(string) $denomination] = (int) ($data['d' . $denomination] ?? 0);
            }
            $day = $data['day'] instanceof DateTimeImmutable ? $data['day'] : $this->books->today();
            $target = $data['target'] instanceof MoneyAccount ? $data['target'] : null;
            $witness = is_string($data['witness'] ?? null) ? $data['witness'] : null;
            $violations = $closing ? $this->cash->closeViolations($account, $target, $day) : $this->cash->countViolations($account, $day);
            $this->addErrors($form, $violations);
            if ($violations === []) {
                if ($closing && $target !== null) {
                    $this->cash->closeBox($account, $target, $day, $pieces, (string) $data['countedBy'], $witness, $this->actor());
                } else {
                    $this->cash->count($account, $day, $pieces, (string) $data['countedBy'], $witness, $this->actor());
                }

                return $this->redirectToRoute('app_admin_association_accounts');
            }
        }

        return $this->render('@Association/admin/books/count.html.twig', [
            'active' => $this->active(),
            'form' => $form,
            'account' => $account,
            'closing' => $closing,
            'denominations' => CashService::DENOMINATIONS,
            'balance' => $this->books->balanceThrough($account, $this->books->today()),
            'adminTabs' => $this->getTabs(),
            'adminTop' => $this->formTop(
                $closing ? 'association_admin_books.title_close_box' : 'association_admin_books.title_count',
                $this->back('app_admin_association_accounts'),
            ),
        ]);
    }

    private function accountForm(Request $request, Organization $organization, MoneyAccount $account): Response
    {
        $locked = $this->chart->hasClosedBookings($account);
        $inUse = $this->chart->isAccountInUse($account);
        $builder = $this->createFormBuilder($account, ['data_class' => MoneyAccount::class, 'disabled' => !$this->mayManageFinances($request)])->add(
            'name',
            TextType::class,
            [
                'label' => 'association_admin_books.field_name',
                'help' => $locked ? 'association_admin_books.help_name_locked' : null,
                'disabled' => $locked,
                'constraints' => [new NotBlank(), new Length(max: 191)],
            ],
        );
        if ($account->isBank()) {
            $builder->add('iban', TextType::class, [
                'label' => 'association_admin_books.field_iban',
                'required' => false,
                'constraints' => [new Length(max: 34)],
            ]);
        }
        $builder->add('exportAccount', TextType::class, [
            'label' => 'association_admin_books.field_export_account',
            'help' => 'association_admin_books.help_export_account',
            'required' => false,
            'constraints' => [new Length(max: 16)],
        ])->add('openingBalance', MoneyType::class, [
            ...$this->moneyOptions($organization, 'association_admin_books.field_opening_balance'),
            'disabled' => $inUse,
            'help' => 'association_admin_books.help_opening',
        ])->add('openingOn', DateType::class, [
            ...$this->dateOptions('association_admin_books.field_opening_on'),
            'disabled' => $inUse,
        ])->add('position', IntegerType::class, ['label' => 'association_admin_books.field_position'])->add('archived', CheckboxType::class, [
            'label' => 'association_admin_books.field_archived',
            'required' => false,
        ]);
        $form = $builder->getForm();
        $balanceBefore = $account->getOpeningBalance();
        $openingBefore = $account->getOpeningOn();
        $form->handleRequest($request);
        if ($form->isSubmitted()) {
            $this->addErrors($form, $this->chart->openingViolations($account, $balanceBefore, $openingBefore));
        }
        if ($form->isSubmitted() && $form->isValid()) {
            $this->chart->saveAccount($account, $this->actor());

            return $this->redirectToRoute('app_admin_association_accounts');
        }
        $title = $account->getId() === null ? $this->translator->trans($account->getKind()->label()) : $account->getName();

        return $this->render('@Association/admin/books/form.html.twig', [
            'active' => $this->active(),
            'form' => $form,
            'adminTabs' => $this->getTabs(),
            'adminTop' => new AdminTop(info: [$this->heading($title)], actions: [$this->back('app_admin_association_accounts')]),
        ]);
    }

    private function categoryForm(Request $request, Organization $organization, Category $category): Response
    {
        $locked = $this->chart->hasClosedBookings($category);
        $inUse = $this->chart->isCategoryInUse($category);
        $spheres = [];
        foreach ($this->chart->spheres($organization) as $sphere) {
            $spheres['association_admin_books.sphere_' . $sphere] = $sphere;
        }
        $form = $this
            ->createFormBuilder($category, ['data_class' => Category::class, 'disabled' => !$this->mayManageFinances($request)])
            ->add('name', TextType::class, [
                'label' => 'association_admin_books.field_name',
                'help' => $locked ? 'association_admin_books.help_name_locked' : null,
                'disabled' => $locked,
                'constraints' => [new NotBlank(), new Length(max: 191)],
            ])
            ->add('direction', EnumType::class, [
                'label' => 'association_admin_books.field_direction',
                'class' => CategoryDirection::class,
                'choice_label' => static fn(CategoryDirection $direction): string => $direction->label(),
                'disabled' => $inUse,
            ])
            ->add('sphere', ChoiceType::class, ['label' => 'association_admin_books.field_default_sphere', 'choices' => $spheres])
            ->add('exportAccount', TextType::class, [
                'label' => 'association_admin_books.field_export_account',
                'help' => 'association_admin_books.help_export_account',
                'required' => false,
                'constraints' => [new Length(max: 16)],
            ])
            ->add('position', IntegerType::class, ['label' => 'association_admin_books.field_position'])
            ->add('archived', CheckboxType::class, ['label' => 'association_admin_books.field_archived', 'required' => false])
            ->getForm();
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->chart->saveCategory($category, $this->actor());

            return $this->redirectToRoute('app_admin_association_accounts');
        }
        $title = $category->getId() === null ? $this->translator->trans('association_admin_books.title_new_category') : $category->getName();

        return $this->render('@Association/admin/books/form.html.twig', [
            'active' => $this->active(),
            'form' => $form,
            'adminTabs' => $this->getTabs(),
            'adminTop' => new AdminTop(info: [$this->heading($title)], actions: [$this->back('app_admin_association_accounts')]),
        ]);
    }
}
