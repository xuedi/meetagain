<?php declare(strict_types=1);

namespace Plugin\Association\Controller\Admin;

use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\Actions\AdminTopActionButton;
use App\Admin\Top\AdminTop;
use App\Admin\Top\Infos\AdminTopInfoHtml;
use DateTimeImmutable;
use Plugin\Association\Entity\Mandate;
use Plugin\Association\Entity\MandateChannel;
use Plugin\Association\Entity\MandateState;
use Plugin\Association\Entity\Member;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Service\MandateService;
use Plugin\Association\Service\OrganizationService;
use Plugin\Association\Service\RegisterService;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints\Bic;
use Symfony\Component\Validator\Constraints\Iban;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/association/mandates')]
#[IsGranted(RegisterChecker::FINANCE_READ_ATTRIBUTE)]
final class MandateController extends AbstractFinanceController implements AdminNavigationInterface, AdminTabsInterface
{
    public function __construct(
        TranslatorInterface $translator,
        OrganizationService $organizations,
        private readonly MandateService $mandates,
        private readonly RegisterService $register,
    ) {
        parent::__construct($translator, 'mandates', $organizations);
    }

    #[Route('', name: 'app_admin_association_mandates', methods: ['GET'])]
    public function list(): Response
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return $this->redirectToRoute('app_admin_association_organization');
        }

        $rows = [];
        $usable = 0;
        foreach ($this->mandates->all($organization) as $mandate) {
            $state = $this->mandates->stateOf($mandate);
            $usable += $state === MandateState::Usable ? 1 : 0;
            $rows[] = ['mandate' => $mandate, 'state' => $state, 'iban' => $this->mandates->maskedIban($mandate)];
        }
        $info = [new AdminTopInfoHtml($this->summary($usable, 'association_admin_mandates.summary_usable'))];
        if (!$organization->collectsDebits()) {
            $info[] = $this->tagInfo('is-warning', 'association_admin_mandates.tag_no_creditor');
        }
        $actions = [];
        if ($this->isGranted(RegisterChecker::FINANCE_ATTRIBUTE)) {
            $actions[] = new AdminTopActionButton(
                label: $this->translator->trans('association_admin_mandates.button_new'),
                target: $this->generateUrl('app_admin_association_mandates_new'),
                icon: 'plus',
            );
        }

        return $this->render('@Association/admin/mandates/list.html.twig', [
            'active' => $this->active(),
            'rows' => $rows,
            'adminTabs' => $this->getTabs(),
            'adminTop' => new AdminTop(info: $info, actions: $actions),
        ]);
    }

    #[Route('/new', name: 'app_admin_association_mandates_new', methods: ['GET', 'POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function new(Request $request): Response
    {
        $organization = $this->organization();
        $payers = [];
        foreach ($this->register->current($organization) as $member) {
            if ($member->getPayer() === null) {
                $payers[] = $member;
            }
        }
        $form = $this
            ->createFormBuilder(['payer' => null, 'holder' => '', 'iban' => '', 'bic' => null, 'signedOn' => $this->mandates->today(), 'reference' => null])
            ->add('payer', EntityType::class, [
                'label' => 'association_admin_mandates.field_payer',
                'help' => 'association_admin_mandates.help_payer',
                'class' => Member::class,
                'choice_translation_domain' => false,
                'choices' => $payers,
                'choice_label' => static fn(Member $member): string => sprintf('%d - %s', $member->getMemberNumber(), $member->getDisplayName()),
                'placeholder' => '',
                'constraints' => [new NotNull()],
            ])
            ->add('holder', TextType::class, [
                'label' => 'association_admin_mandates.field_holder',
                'help' => 'association_admin_mandates.help_holder',
                'required' => false,
                'constraints' => [new Length(max: 70)],
            ])
            ->add('iban', TextType::class, [
                'label' => 'association_admin_mandates.field_iban',
                'constraints' => [new NotBlank(), new Iban()],
            ])
            ->add('bic', TextType::class, [
                'label' => 'association_admin_mandates.field_bic',
                'required' => false,
                'constraints' => [new Bic()],
            ])
            ->add('signedOn', DateType::class, [
                'label' => 'association_admin_mandates.field_signed_on',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'html5' => false,
                'format' => 'yyyy-MM-dd',
                'constraints' => [new NotNull()],
            ])
            ->add('reference', TextType::class, [
                'label' => 'association_admin_mandates.field_reference',
                'help' => 'association_admin_mandates.help_reference',
                'required' => false,
                'constraints' => [new Length(max: 35)],
            ])
            ->getForm();
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{payer: Member, holder: ?string, iban: string, bic: ?string, signedOn: DateTimeImmutable, reference: ?string} $data */
            $data = $form->getData();
            $mandate = $this->mandates->draft($data['payer'], MandateChannel::Paper);
            $mandate->setSignedOn($data['signedOn']);
            $holder = trim((string) $data['holder']);
            if ($holder !== '') {
                $mandate->setHolder($holder);
            }
            $mandate->setBic($data['bic'] === null || $data['bic'] === '' ? null : strtoupper($data['bic']));
            $reference = trim((string) $data['reference']);
            if ($reference !== '') {
                $mandate->setReference($reference);
            }
            $violations = $this->mandates->violations($mandate, $data['iban']);
            $this->addErrors($form, $violations);
            if ($violations === []) {
                $this->mandates->record($mandate, $data['iban'], $this->actor());

                return $this->redirectToRoute('app_admin_association_mandates_show', ['id' => $mandate->getId()]);
            }
        }

        return $this->render('@Association/admin/mandates/new.html.twig', [
            'active' => $this->active(),
            'form' => $form,
            'adminTabs' => $this->getTabs(),
            'adminTop' => $this->formTop('association_admin_mandates.title_new', $this->back('app_admin_association_mandates')),
        ]);
    }

    #[Route('/{id}', name: 'app_admin_association_mandates_show', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function show(Request $request, int $id): Response
    {
        $mandate = $this->requireMandate($id);
        $mayManage = $this->mayManageFinances($request);
        $referenceForm = $this
            ->createFormBuilder($mandate, ['data_class' => Mandate::class, 'disabled' => !$mayManage || $mandate->isUsed()])
            ->add('reference', TextType::class, [
                'label' => 'association_admin_mandates.field_reference',
                'help' => 'association_admin_mandates.help_reference_locked',
                'constraints' => [new NotBlank(), new Length(max: 35)],
            ])
            ->getForm();
        $referenceForm->handleRequest($request);
        if ($referenceForm->isSubmitted() && $referenceForm->isValid() && !$mandate->isUsed()) {
            $violations = $this->mandates->violations($mandate, (string) $this->mandates->ibanOf($mandate));
            $this->addErrors($referenceForm, $violations);
            if ($violations === []) {
                $this->mandates->updateReference($mandate, $this->actor());

                return $this->redirectToRoute('app_admin_association_mandates_show', ['id' => $id]);
            }
        }

        return $this->showPage($mandate, $referenceForm, $this->revokeForm($mandate));
    }

    #[Route('/{id}/revoke', name: 'app_admin_association_mandates_revoke', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function revoke(Request $request, int $id): Response
    {
        $mandate = $this->requireMandate($id);
        $form = $this->revokeForm($mandate);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid() && $mandate->getRevokedOn() === null) {
            /** @var array{revokedOn: DateTimeImmutable, reason: string} $data */
            $data = $form->getData();
            $this->mandates->revoke($mandate, $data['revokedOn'], $data['reason'], $this->actor());

            return $this->redirectToRoute('app_admin_association_mandates_show', ['id' => $id]);
        }

        return $this->redirectToRoute('app_admin_association_mandates_show', ['id' => $id]);
    }

    #[Route('/blank/{member}', name: 'app_admin_association_mandates_blank', requirements: ['member' => '\d+'], methods: ['GET'])]
    public function blank(int $member): Response
    {
        $organization = $this->organization();
        $payer = $this->register->find($organization, $member);
        if ($payer === null) {
            throw $this->createNotFoundException('Member not found in the current association.');
        }
        $payer = $payer->getPayer() ?? $payer;

        return $this->render('@Association/admin/mandates/blank.html.twig', [
            'organization' => $organization,
            'payer' => $payer,
            'reference' => $this->mandates->nextReference($payer),
        ]);
    }

    private function showPage(Mandate $mandate, FormInterface $referenceForm, FormInterface $revokeForm): Response
    {
        $state = $this->mandates->stateOf($mandate);
        $info = [
            $this->heading($mandate->getReference()),
            $this->tagInfo($state->tagVariant(), $state->label()),
        ];
        $actions = [new AdminTopActionButton(
            label: $this->translator->trans('association_admin_mandates.button_blank'),
            target: $this->generateUrl('app_admin_association_mandates_blank', ['member' => $mandate->getPayer()->getId()]),
            icon: 'print',
        )];
        $actions[] = $this->back('app_admin_association_mandates');

        return $this->render('@Association/admin/mandates/show.html.twig', [
            'active' => $this->active(),
            'mandate' => $mandate,
            'state' => $state,
            'iban' => $this->isGranted(RegisterChecker::FINANCE_ATTRIBUTE) ? $this->mandates->formattedIban($mandate) : $this->mandates->maskedIban($mandate),
            'lapsesOn' => $this->mandates->lapsesOn($mandate),
            'referenceForm' => $referenceForm,
            'revokeForm' => $revokeForm,
            'adminTabs' => $this->getTabs(),
            'adminTop' => new AdminTop(info: $info, actions: $actions),
        ]);
    }

    private function revokeForm(Mandate $mandate): FormInterface
    {
        return $this
            ->createFormBuilder(['revokedOn' => $this->mandates->today(), 'reason' => ''], [
                'action' => $this->generateUrl('app_admin_association_mandates_revoke', ['id' => $mandate->getId()]),
            ])
            ->add('revokedOn', DateType::class, [
                'label' => 'association_admin_mandates.field_revoked_on',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'html5' => false,
                'format' => 'yyyy-MM-dd',
                'constraints' => [new NotNull()],
            ])
            ->add('reason', TextType::class, [
                'label' => 'association_admin_mandates.field_revoke_reason',
                'constraints' => [new NotBlank(), new Length(max: 191)],
            ])
            ->getForm();
    }

    private function requireMandate(int $id): Mandate
    {
        $mandate = $this->mandates->find($this->organization(), $id);
        if ($mandate === null) {
            throw $this->createNotFoundException('Mandate not found in the current association.');
        }

        return $mandate;
    }
}
