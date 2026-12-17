<?php declare(strict_types=1);

namespace Plugin\Association\Controller\Admin;

use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\Actions\AdminTopActionButton;
use App\Admin\Top\AdminTop;
use App\Admin\Top\Infos\AdminTopInfoHtml;
use DateTimeImmutable;
use Plugin\Association\Entity\BankEntry;
use Plugin\Association\Entity\Contact;
use Plugin\Association\Entity\Donation;
use Plugin\Association\Entity\DonationKind;
use Plugin\Association\Entity\DonationOrigin;
use Plugin\Association\Entity\Member;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Service\BankService;
use Plugin\Association\Service\DonationService;
use Plugin\Association\Service\OrganizationService;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Constraints\Positive;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/association/donations')]
#[IsGranted(RegisterChecker::FINANCE_READ_ATTRIBUTE)]
final class DonationController extends AbstractFinanceController implements AdminNavigationInterface, AdminTabsInterface
{
    public function __construct(
        TranslatorInterface $translator,
        OrganizationService $organizations,
        private readonly DonationService $donations,
        private readonly BankService $bank,
    ) {
        parent::__construct($translator, 'donations', $organizations);
    }

    #[Route('', name: 'app_admin_association_donations', methods: ['GET'])]
    public function list(): Response
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return $this->redirectToRoute('app_admin_association_organization');
        }

        $donations = $this->donations->all($organization);
        $total = 0;
        foreach ($donations as $donation) {
            $total += $donation->getAmount();
        }
        $actions = [];
        if ($this->isGranted(RegisterChecker::FINANCE_ATTRIBUTE)) {
            $actions[] = new AdminTopActionButton(
                label: $this->translator->trans('association_admin_donations.button_new'),
                target: $this->generateUrl('app_admin_association_donations_new'),
                icon: 'plus',
            );
            $actions[] = new AdminTopActionButton(
                label: $this->translator->trans('association_admin_donations.button_new_donor'),
                target: $this->generateUrl('app_admin_association_donations_donor_new'),
                icon: 'user-plus',
            );
        }

        return $this->render('@Association/admin/donations/list.html.twig', [
            'active' => $this->active(),
            'donations' => $donations,
            'donors' => $this->donations->donors($organization),
            'total' => $total,
            'currency' => $organization->getCurrency(),
            'adminTabs' => $this->getTabs(),
            'adminTop' => new AdminTop(info: [new AdminTopInfoHtml($this->summary(
                count($donations),
                'association_admin_donations.summary_total',
            ))], actions: $actions),
        ]);
    }

    #[Route('/new', name: 'app_admin_association_donations_new', methods: ['GET', 'POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function new(Request $request): Response
    {
        $organization = $this->organization();
        $entry = null;
        $entryId = $request->query->getInt('entry');
        if ($entryId > 0) {
            $entry = $this->bank->find($organization, $entryId);
            if (!$entry instanceof BankEntry) {
                throw $this->createNotFoundException('Bank entry not found in the current association.');
            }
        }
        $prefill = $entry === null ? null : $this->donations->prefillFrom($entry);
        $defaults = [
            'member' => $prefill['member'] ?? null,
            'donor' => null,
            'receivedOn' => $prefill['receivedOn'] ?? $this->donations->today(),
            'kind' => DonationKind::Money,
            'amount' => $prefill['amount'] ?? null,
            'description' => null,
            'origin' => null,
            'valuation' => null,
        ];
        $form = $this
            ->createFormBuilder($defaults)
            ->add('member', EntityType::class, [
                'label' => 'association_admin_donations.field_member',
                'class' => Member::class,
                'choice_translation_domain' => false,
                'choices' => $this->donations->memberChoices($organization),
                'choice_label' => static fn(Member $member): string => sprintf('%d - %s', $member->getMemberNumber(), $member->getDisplayName()),
                'required' => false,
                'placeholder' => 'association_admin_donations.field_member_none',
            ])
            ->add('donor', EntityType::class, [
                'label' => 'association_admin_donations.field_donor',
                'help' => 'association_admin_donations.help_donor',
                'class' => Contact::class,
                'choice_translation_domain' => false,
                'choices' => $this->donations->donors($organization),
                'choice_label' => static fn(Contact $donor): string => $donor->getName(),
                'required' => false,
                'placeholder' => 'association_admin_donations.field_donor_none',
            ])
            ->add('receivedOn', DateType::class, [
                'label' => 'association_admin_donations.field_received_on',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'html5' => false,
                'format' => 'yyyy-MM-dd',
                'constraints' => [new NotNull()],
            ])
            ->add('kind', EnumType::class, [
                'label' => 'association_admin_donations.field_kind',
                'class' => DonationKind::class,
                'choice_label' => static fn(DonationKind $kind): string => $kind->label(),
            ])
            ->add('amount', MoneyType::class, [
                ...$this->moneyOptions($organization, 'association_admin_donations.field_amount'),
                'help' => 'association_admin_donations.help_amount',
                'constraints' => [new NotNull(), new Positive()],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'association_admin_donations.field_description',
                'help' => 'association_admin_donations.help_description',
                'required' => false,
            ])
            ->add('origin', EnumType::class, [
                'label' => 'association_admin_donations.field_origin',
                'class' => DonationOrigin::class,
                'choice_label' => static fn(DonationOrigin $origin): string => $origin->label(),
                'required' => false,
                'placeholder' => '',
            ])
            ->add('valuation', TextareaType::class, [
                'label' => 'association_admin_donations.field_valuation',
                'help' => 'association_admin_donations.help_valuation',
                'required' => false,
            ])
            ->getForm();
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{member: ?Member, donor: ?Contact, receivedOn: DateTimeImmutable, kind: DonationKind, amount: int, description: ?string, origin: ?DonationOrigin, valuation: ?string} $data */
            $data = $form->getData();
            $donation = new Donation(
                $organization,
                $data['member'],
                $data['donor'],
                $data['receivedOn'],
                $data['kind'],
                $data['amount'],
                $this->donations->now(),
            );
            $donation->setDescription($data['description']);
            $donation->setOrigin($data['origin']);
            $donation->setValuation($data['valuation']);
            $violations = $this->donations->violations($donation, $entry);
            $this->addErrors($form, $violations);
            if ($violations === []) {
                $this->donations->record($donation, $entry, $this->actor());

                return $this->redirectToRoute('app_admin_association_donations');
            }
        }

        $back = $entry === null ? $this->back('app_admin_association_donations') : $this->back('app_admin_association_bank_entry', ['id' => $entry->getId()]);

        return $this->render('@Association/admin/donations/new.html.twig', [
            'active' => $this->active(),
            'form' => $form,
            'entry' => $entry,
            'adminTabs' => $this->getTabs(),
            'adminTop' => $this->formTop('association_admin_donations.title_new', $back),
        ]);
    }

    #[Route('/{id}/delete', name: 'app_admin_association_donations_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function delete(Request $request, int $id): Response
    {
        $donation = $this->donations->find($this->organization(), $id);
        if ($donation === null) {
            throw $this->createNotFoundException('Donation not found in the current association.');
        }
        $this->requireToken($request, 'association_donations_delete' . $id);
        if (!$this->donations->delete($donation, $this->actor())) {
            $this->addFlash('error', 'association_admin_donations.flash_receipted');
        }

        return $this->redirectToRoute('app_admin_association_donations');
    }

    #[Route('/donors/new', name: 'app_admin_association_donations_donor_new', methods: ['GET', 'POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function newDonor(Request $request): Response
    {
        return $this->donorForm($request, $this->donations->draftDonor($this->organization()));
    }

    #[Route('/donors/{id}', name: 'app_admin_association_donations_donor', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function donor(Request $request, int $id): Response
    {
        $donor = $this->donations->findDonor($this->organization(), $id);
        if ($donor === null) {
            throw $this->createNotFoundException('Contact not found in the current association.');
        }

        return $this->donorForm($request, $donor);
    }

    private function donorForm(Request $request, Contact $donor): Response
    {
        $form = $this
            ->createFormBuilder($donor, ['data_class' => Contact::class, 'disabled' => !$this->mayManageFinances($request)])
            ->add('name', TextType::class, ['label' => 'association_admin_donations.field_donor_name', 'constraints' => [new NotBlank(), new Length(max: 191)]])
            ->add('street', TextType::class, [
                'label' => 'association_admin_donations.field_street',
                'required' => false,
                'constraints' => [new Length(max: 191)],
            ])
            ->add('postalCode', TextType::class, [
                'label' => 'association_admin_donations.field_postal_code',
                'required' => false,
                'constraints' => [new Length(max: 32)],
            ])
            ->add('city', TextType::class, ['label' => 'association_admin_donations.field_city', 'required' => false, 'constraints' => [new Length(max: 191)]])
            ->add('email', EmailType::class, [
                'label' => 'association_admin_donations.field_email',
                'required' => false,
                'constraints' => [new Email(), new Length(max: 191)],
            ])
            ->getForm();
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->donations->saveDonor($donor, $this->actor());

            return $this->redirectToRoute('app_admin_association_donations_donor', ['id' => $donor->getId()]);
        }

        $title = $donor->getId() === null ? $this->translator->trans('association_admin_donations.title_new_donor') : $donor->getName();
        $top = new AdminTop(info: [$this->heading($title)], actions: [$this->back('app_admin_association_donations')]);

        return $this->render('@Association/admin/donations/donor.html.twig', [
            'active' => $this->active(),
            'form' => $form,
            'adminTabs' => $this->getTabs(),
            'adminTop' => $top,
        ]);
    }
}
