<?php declare(strict_types=1);

namespace Plugin\Association\Controller\Admin;

use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\Actions\AdminTopActionButton;
use App\Admin\Top\AdminTop;
use DateTimeImmutable;
use Plugin\Association\Entity\AllowanceDeclaration;
use Plugin\Association\Entity\Contact;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\MoneyAccount;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Service\AllowanceService;
use Plugin\Association\Service\BooksService;
use Plugin\Association\Service\ChartService;
use Plugin\Association\Service\DonationService;
use Plugin\Association\Service\OrganizationService;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Constraints\Positive;
use Symfony\Component\Validator\Constraints\PositiveOrZero;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/association/books/allowances')]
#[IsGranted(RegisterChecker::FINANCE_READ_ATTRIBUTE)]
final class AllowanceController extends AbstractFinanceController implements AdminNavigationInterface, AdminTabsInterface
{
    public function __construct(
        TranslatorInterface $translator,
        OrganizationService $organizations,
        private readonly AllowanceService $allowances,
        private readonly BooksService $books,
        private readonly ChartService $chart,
        private readonly DonationService $donations,
    ) {
        parent::__construct($translator, 'allowances', $organizations);
    }

    #[Route('', name: 'app_admin_association_allowances', methods: ['GET'])]
    public function list(Request $request): Response
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return $this->redirectToRoute('app_admin_association_organization');
        }
        $this->chart->setUp($organization);
        $year = $request->query->getInt('year', (int) $this->books->today()->format('Y'));
        $actions = [];
        if ($this->isGranted(RegisterChecker::FINANCE_ATTRIBUTE) && $this->allowances->kinds($organization) !== []) {
            $actions[] = new AdminTopActionButton(
                label: $this->translator->trans('association_admin_allowances.button_pay'),
                target: $this->generateUrl('app_admin_association_allowances_new'),
                icon: 'plus',
            );
            $actions[] = new AdminTopActionButton(
                label: $this->translator->trans('association_admin_allowances.button_new_contact'),
                target: $this->generateUrl('app_admin_association_donations_donor_new'),
                icon: 'user-plus',
            );
        }

        return $this->render('@Association/admin/allowances/list.html.twig', [
            'active' => $this->active(),
            'year' => $year,
            'kinds' => $this->allowances->kinds($organization),
            'rows' => $this->allowances->yearRows($organization, $year),
            'capRows' => $this->allowances->capRows($organization, $year),
            'payments' => $this->allowances->ofYear($organization, $year),
            'currency' => $organization->getCurrency(),
            'adminTabs' => $this->getTabs(),
            'adminTop' => new AdminTop(info: [$this->heading($this->translator->trans('association_admin_allowances.title_year', [
                '%year%' => $year,
            ]))], actions: $actions),
        ]);
    }

    #[Route('/new', name: 'app_admin_association_allowances_new', methods: ['GET', 'POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function new(Request $request): Response
    {
        $organization = $this->organization();
        $this->chart->setUp($organization);
        $kinds = [];
        foreach ($this->allowances->kinds($organization) as $kind) {
            $kinds[$this->allowances->kindLabel($kind->key)] = $kind->key;
        }
        $form = $this
            ->createFormBuilder([
                'member' => null,
                'contact' => null,
                'kind' => null,
                'activity' => '',
                'amount' => null,
                'paidOn' => $this->books->today(),
                'account' => $this->chart->bankAccount($organization),
            ])
            ->add('member', EntityType::class, [
                'label' => 'association_admin_allowances.field_member',
                'class' => Member::class,
                'choice_translation_domain' => false,
                'choices' => $this->donations->memberChoices($organization),
                'choice_label' => static fn(Member $member): string => sprintf('%d - %s', $member->getMemberNumber(), $member->getDisplayName()),
                'required' => false,
                'placeholder' => 'association_admin_allowances.field_member_none',
            ])
            ->add('contact', EntityType::class, [
                'label' => 'association_admin_allowances.field_contact',
                'help' => 'association_admin_allowances.help_contact',
                'class' => Contact::class,
                'choice_translation_domain' => false,
                'choices' => $this->allowances->contacts($organization),
                'choice_label' => static fn(Contact $contact): string => $contact->getName(),
                'required' => false,
                'placeholder' => 'association_admin_allowances.field_contact_none',
            ])
            ->add('kind', ChoiceType::class, ['label' => 'association_admin_allowances.field_kind', 'choices' => $kinds, 'constraints' => [new NotNull()]])
            ->add('activity', TextType::class, [
                'label' => 'association_admin_allowances.field_activity',
                'help' => 'association_admin_allowances.help_activity',
                'constraints' => [new NotBlank(), new Length(max: 191)],
            ])
            ->add('amount', MoneyType::class, [
                ...$this->moneyOptions($organization, 'association_admin_allowances.field_amount'),
                'constraints' => [new NotNull(), new Positive()],
            ])
            ->add('paidOn', DateType::class, $this->dateOptions('association_admin_allowances.field_paid_on'))
            ->add('account', EntityType::class, [
                'label' => 'association_admin_allowances.field_account',
                'class' => MoneyAccount::class,
                'choice_translation_domain' => false,
                'choices' => $this->chart->openAccounts($organization),
                'choice_label' => static fn(MoneyAccount $account): string => $account->getName(),
                'constraints' => [new NotNull()],
            ])
            ->getForm();
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{member: ?Member, contact: ?Contact, kind: string, activity: string, amount: int, paidOn: DateTimeImmutable, account: MoneyAccount} $data */
            $data = $form->getData();
            $violations = $this->allowances->violations(
                $organization,
                $data['member'],
                $data['contact'],
                $data['kind'],
                $data['amount'],
                $data['paidOn'],
                $data['account'],
            );
            $this->addErrors($form, $violations);
            if ($violations === []) {
                $this->allowances->pay(
                    $organization,
                    $data['member'],
                    $data['contact'],
                    $data['kind'],
                    $data['activity'],
                    $data['amount'],
                    $data['paidOn'],
                    $data['account'],
                    $this->actor(),
                );

                return $this->redirectToRoute('app_admin_association_allowances', ['year' => $data['paidOn']->format('Y')]);
            }
        }

        return $this->render('@Association/admin/books/form.html.twig', [
            'active' => $this->active(),
            'form' => $form,
            'adminTabs' => $this->getTabs(),
            'adminTop' => $this->formTop('association_admin_allowances.title_pay', $this->back('app_admin_association_allowances')),
        ]);
    }

    #[Route('/declarations/request', name: 'app_admin_association_allowances_request', methods: ['POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function request(Request $request): Response
    {
        $organization = $this->organization();
        $this->requireToken($request, 'association_allowances_request');
        [$member, $contact] = $this->recipient($organization, $request->request->getString('recipient'));
        $kind = $request->request->getString('kind');
        $year = $request->request->getInt('year');
        if ($member === null && $contact === null || $this->allowances->kind($organization, $kind) === null) {
            throw $this->createNotFoundException('Recipient not found in the current association.');
        }
        $declaration = $this->allowances->request($organization, $member, $contact, $kind, $year, $this->actor());

        return $this->redirectToRoute('app_admin_association_allowances_declaration', ['id' => $declaration->getId()]);
    }

    #[Route('/declarations/{id}', name: 'app_admin_association_allowances_declaration', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function declaration(Request $request, int $id): Response
    {
        $organization = $this->organization();
        $declaration = $this->allowances->findDeclaration($organization, $id);
        if (!$declaration instanceof AllowanceDeclaration) {
            throw $this->createNotFoundException('Declaration not found in the current association.');
        }
        $form = null;
        if (!$declaration->isSigned()) {
            $form = $this
                ->createFormBuilder(['elsewhere' => 0, 'signedOn' => $this->books->today()], ['disabled' => !$this->mayManageFinances($request)])
                ->add('elsewhere', MoneyType::class, [
                    ...$this->moneyOptions($organization, 'association_admin_allowances.field_elsewhere'),
                    'help' => 'association_admin_allowances.help_elsewhere',
                    'constraints' => [new NotNull(), new PositiveOrZero()],
                ])
                ->add('signedOn', DateType::class, $this->dateOptions('association_admin_allowances.field_signed_on'))
                ->getForm();
            $form->handleRequest($request);
            if ($form->isSubmitted() && $form->isValid()) {
                /** @var array{elsewhere: int, signedOn: DateTimeImmutable} $data */
                $data = $form->getData();
                $violations = $this->allowances->signViolations($declaration, $data['elsewhere']);
                $this->addErrors($form, $violations);
                if ($violations === []) {
                    $this->allowances->sign($declaration, $data['elsewhere'], $data['signedOn'], false, $this->actor());

                    return $this->redirectToRoute('app_admin_association_allowances_declaration', ['id' => $id]);
                }
            }
        }

        $subtitle = sprintf('%s %d', $this->allowances->kindLabel($declaration->getKind()), $declaration->getYear());
        $top = new AdminTop(info: [$this->heading($declaration->getRecipientName(), $subtitle)], actions: [$this->back('app_admin_association_allowances')]);

        return $this->render('@Association/admin/allowances/declaration.html.twig', [
            'active' => $this->active(),
            'declaration' => $declaration,
            'form' => $form,
            'kindLabel' => $this->allowances->kindLabel($declaration->getKind()),
            'adminTabs' => $this->getTabs(),
            'adminTop' => $top,
        ]);
    }

    /**
     * @return array{0: ?Member, 1: ?Contact}
     */
    private function recipient(Organization $organization, string $key): array
    {
        $id = (int) substr($key, 1);
        if (str_starts_with($key, 'm')) {
            foreach ($this->donations->memberChoices($organization) as $member) {
                if ($member->getId() === $id) {
                    return [$member, null];
                }
            }
        }
        if (str_starts_with($key, 'c')) {
            foreach ($this->allowances->contacts($organization) as $contact) {
                if ($contact->getId() === $id) {
                    return [null, $contact];
                }
            }
        }

        return [null, null];
    }
}
