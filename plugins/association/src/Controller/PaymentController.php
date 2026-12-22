<?php declare(strict_types=1);

namespace Plugin\Association\Controller;

use App\Controller\AbstractController;
use App\Security\OpenWhileRestricted;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\Receipt;
use Plugin\Association\Service\AllowanceService;
use Plugin\Association\Service\ChargeService;
use Plugin\Association\Service\MandateService;
use Plugin\Association\Service\NoticeService;
use Plugin\Association\Service\OrganizationService;
use Plugin\Association\Service\OverviewService;
use Plugin\Association\Service\ReceiptService;
use Plugin\Association\Service\RegisterService;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Validator\Constraints\Iban;
use Symfony\Component\Validator\Constraints\IsTrue;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

#[Route('/association/payments')]
#[IsGranted('ROLE_USER')]
final class PaymentController extends AbstractController
{
    public function __construct(
        private readonly OrganizationService $organizations,
        private readonly RegisterService $register,
        private readonly OverviewService $overview,
        private readonly ChargeService $ledger,
        private readonly MandateService $mandates,
        private readonly NoticeService $notices,
        private readonly ReceiptService $receipts,
        private readonly AllowanceService $allowances,
    ) {}

    #[Route('', name: 'app_association_payments', methods: ['GET'])]
    public function index(): Response
    {
        [$organization, $member] = $this->viewer();

        return $this->page($organization, $member, $this->mandateForm(), Response::HTTP_OK);
    }

    #[Route('/mandate', name: 'app_association_payments_mandate', methods: ['POST'])]
    #[OpenWhileRestricted]
    public function grant(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('association_payments_mandate', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
        [$organization, $member] = $this->viewer();
        if (!$this->mayGrant($organization, $member)) {
            throw $this->createNotFoundException('Online mandates are not offered here.');
        }
        $form = $this->mandateForm();
        $form->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->page($organization, $member, $form, Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        /** @var array{holder: string, iban: string, confirm: bool} $data */
        $data = $form->getData();
        $this->mandates->grantOnline($member, $data['holder'], $data['iban'], $this->getAuthedUser(), $request->getLocale());
        $this->addFlash('success', 'association_membership.flash_mandate_granted');

        return $this->redirectToRoute('app_association_payments');
    }

    #[Route('/mandate/revoke', name: 'app_association_payments_mandate_revoke', methods: ['POST'])]
    #[OpenWhileRestricted]
    public function revoke(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('association_payments_mandate_revoke', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
        [, $member] = $this->viewer();
        $mandate = $this->mandates->usableFor($member);
        if ($mandate !== null) {
            $this->mandates->revoke($mandate, $this->mandates->today(), 'association_membership.revoked_by_member', $this->getAuthedUser());
            $this->addFlash('success', 'association_membership.flash_mandate_revoked');
        }

        return $this->redirectToRoute('app_association_payments');
    }

    #[Route('/receipts/{id}', name: 'app_association_payments_receipt', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function receipt(int $id): Response
    {
        [$organization, $member] = $this->viewer();
        $receipt = $this->receipts->find($organization, $id);
        if (!$receipt instanceof Receipt || $receipt->getMember() !== $member) {
            throw $this->createNotFoundException('No receipt of yours with this id.');
        }

        return $this->render('@Association/receipts/print.html.twig', [
            'receipt' => $receipt,
            'back' => $this->generateUrl('app_association_payments'),
        ]);
    }

    #[Route('/declarations/{id}', name: 'app_association_payments_declaration', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[OpenWhileRestricted]
    public function declaration(Request $request, int $id): Response
    {
        [$organization, $member] = $this->viewer();
        $declaration = $this->allowances->findDeclaration($organization, $id);
        if ($declaration === null || $declaration->getMember() !== $member) {
            throw $this->createNotFoundException('No declaration of yours with this id.');
        }
        $violations = [];
        if ($request->isMethod('POST') && !$declaration->isSigned()) {
            if (!$this->isCsrfTokenValid('association_payments_declaration' . $id, (string) $request->request->get('_token'))) {
                throw $this->createAccessDeniedException('Invalid CSRF token.');
            }
            $value = trim(str_replace(',', '.', $request->request->getString('elsewhere')));
            $elsewhere = $value === '' ? 0 : (is_numeric($value) ? (int) round((float) $value * 100) : -1);
            $violations = $request->request->getBoolean('confirm')
                ? $this->allowances->signViolations($declaration, $elsewhere)
                : [new TranslatableMessage('association_membership.violation_declaration_confirm')];
            if ($violations === []) {
                $this->allowances->sign($declaration, $elsewhere, $this->register->today(), true, $this->getAuthedUser());
                $this->addFlash('success', 'association_membership.flash_declaration_signed');

                return $this->redirectToRoute('app_association_payments_declaration', ['id' => $id]);
            }
        }

        return $this->render(
            '@Association/membership/declaration.html.twig',
            [
                'organization' => $organization,
                'menu' => $this->overview->menu($organization, $member, $this->register->today(), 'app_association_payments'),
                'declaration' => $declaration,
                'kindLabel' => $this->allowances->kindLabel($declaration->getKind()),
                'limit' => $this->allowances->limit($organization, $declaration->getKind(), $declaration->getYear()),
                'violations' => $violations,
                'today' => $this->register->today(),
            ],
            new Response(status: $violations === [] ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY),
        );
    }

    private function page(Organization $organization, Member $member, FormInterface $form, int $status): Response
    {
        $today = $this->register->today();
        $paysOwn = $member->getPayer() === null;
        $mandate = $this->mandates->usableFor($member);
        $receipts = [];
        foreach ($this->receipts->ofMember($member) as $receipt) {
            if (!$receipt->isCancelled()) {
                $receipts[] = $receipt;
            }
        }

        return $this->render(
            '@Association/membership/payments.html.twig',
            [
                'organization' => $organization,
                'menu' => $this->overview->menu($organization, $member, $today, 'app_association_payments'),
                'member' => $member,
                'paysOwn' => $paysOwn,
                'charges' => $paysOwn ? $this->ledger->ofPayer($member) : [],
                'mandate' => $mandate,
                'iban' => $mandate === null ? null : $this->mandates->maskedIban($mandate),
                'mayGrant' => $this->mayGrant($organization, $member),
                'form' => $form,
                'account' => $this->notices->accountLine($organization),
                'receipts' => $receipts,
                'declarations' => $this->allowances->declarationsOf($member),
                'today' => $today,
            ],
            new Response(status: $status),
        );
    }

    private function mayGrant(Organization $organization, Member $member): bool
    {
        $isCurrentPayer = !$member->isFormer($this->register->today()) && $member->getPayer() === null;
        $hasMandate = $this->mandates->usableFor($member) !== null;

        return $isCurrentPayer && !$hasMandate && $this->mandates->mayOfferOnline($organization);
    }

    private function mandateForm(): FormInterface
    {
        return $this
            ->createFormBuilder(['holder' => '', 'iban' => '', 'confirm' => false], [
                'action' => $this->generateUrl('app_association_payments_mandate'),
                'csrf_protection' => false,
            ])
            ->add('holder', TextType::class, [
                'label' => 'association_membership.field_mandate_holder',
                'constraints' => [new NotBlank(), new Length(max: 70)],
            ])
            ->add('iban', TextType::class, [
                'label' => 'association_membership.field_mandate_iban',
                'constraints' => [new NotBlank(), new Iban()],
            ])
            ->add('confirm', CheckboxType::class, [
                'label' => 'association_membership.field_mandate_confirm',
                'constraints' => [new IsTrue()],
            ])
            ->getForm();
    }

    /**
     * @return array{Organization, Member}
     */
    private function viewer(): array
    {
        $organization = $this->organizations->currentWhereActive();
        if ($organization === null) {
            throw $this->createNotFoundException('No association in this scope.');
        }
        $member = $this->register->linkedMember($organization, $this->getAuthedUser());
        if ($member === null) {
            throw $this->createNotFoundException('No register entry linked to this account.');
        }

        return [$organization, $member];
    }
}
