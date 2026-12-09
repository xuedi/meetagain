<?php declare(strict_types=1);

namespace Plugin\Association\Controller\Admin;

use App\Activity\ActivityService;
use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\Actions\AdminTopActionButton;
use App\Admin\Top\AdminTop;
use App\Admin\Top\Infos\AdminTopInfoHtml;
use Plugin\Association\Activity\Messages\FinanceChanged;
use Plugin\Association\Entity\ExemptionKind;
use Plugin\Association\Entity\ExemptionNotice;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Sepa\Iban as IbanFormat;
use Plugin\Association\Sepa\Scheme;
use Plugin\Association\Service\OrganizationService;
use Plugin\Association\Service\ReceiptService;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormError;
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
use Symfony\Component\Validator\Constraints\Range;
use Symfony\Component\Validator\Constraints\Regex;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/association/finances')]
#[IsGranted(RegisterChecker::FINANCE_READ_ATTRIBUTE)]
final class FinanceSettingsController extends AbstractFinanceController implements AdminNavigationInterface, AdminTabsInterface
{
    public const int MAX_DUNNING_LEVELS = 5;

    public function __construct(
        TranslatorInterface $translator,
        OrganizationService $organizations,
        private readonly ReceiptService $receipts,
        private readonly Scheme $scheme,
        private readonly IbanFormat $iban,
        private readonly ActivityService $activity,
    ) {
        parent::__construct($translator, 'finances', $organizations);
    }

    #[Route('', name: 'app_admin_association_finances', methods: ['GET', 'POST'])]
    public function settings(Request $request): Response
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return $this->redirectToRoute('app_admin_association_organization');
        }

        $form = $this->settingsForm($organization, $this->mayManageFinances($request));
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid() && $this->applySettings($form, $organization)) {
            $this->organizations->save($organization);
            $this->activity->log(FinanceChanged::TYPE, $this->actor(), ['change' => FinanceChanged::SETTINGS_SAVED, 'id' => (int) $organization->getId()]);

            return $this->redirectToRoute('app_admin_association_finances');
        }

        return $this->render('@Association/admin/finances/settings.html.twig', [
            'active' => $this->active(),
            'form' => $form,
            'notices' => $this->receipts->exemptionNotices($organization),
            'lastDay' => $this->receipts->lastReceiptDay($organization),
            'issuesReceipts' => $this->receipts->issuesReceipts($organization),
            'levels' => range(1, self::MAX_DUNNING_LEVELS),
            'adminTabs' => $this->getTabs(),
            'adminTop' => $this->top($organization),
        ]);
    }

    #[Route('/notice/new', name: 'app_admin_association_finances_notice', methods: ['GET', 'POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function notice(Request $request): Response
    {
        $organization = $this->organization();
        $notice = $this->receipts->draftNotice($organization);
        $hasEarlier = $this->receipts->latestNotice($organization) !== null;
        $form = $this
            ->createFormBuilder($notice, ['data_class' => ExemptionNotice::class])
            ->add('kind', EnumType::class, [
                'label' => 'association_admin_finances.field_exemption_kind',
                'class' => ExemptionKind::class,
                'choice_label' => static fn(ExemptionKind $kind): string => $kind->label(),
            ])
            ->add('issuedOn', DateType::class, [
                'label' => 'association_admin_finances.field_exemption_issued_on',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'html5' => false,
                'format' => 'yyyy-MM-dd',
                'constraints' => [new NotNull()],
            ])
            ->add('taxOffice', TextType::class, [
                'label' => 'association_admin_finances.field_tax_office',
                'constraints' => [new NotBlank(), new Length(max: 191)],
            ])
            ->add('taxNumber', TextType::class, [
                'label' => 'association_admin_finances.field_tax_number',
                'constraints' => [new NotBlank(), new Length(max: 64)],
            ])
            ->add('assessmentPeriod', TextType::class, [
                'label' => 'association_admin_finances.field_assessment_period',
                'help' => 'association_admin_finances.help_assessment_period',
                'required' => false,
                'constraints' => [new Length(max: 191)],
            ])
            ->add('purposes', TextareaType::class, [
                'label' => 'association_admin_finances.field_purposes',
                'help' => 'association_admin_finances.help_purposes',
                'constraints' => [new NotBlank()],
            ])
            ->add('correctionReason', TextType::class, [
                'label' => 'association_admin_finances.field_correction_reason',
                'help' => 'association_admin_finances.help_correction_reason',
                'required' => false,
                'constraints' => [new Length(max: 191)],
            ])
            ->getForm();
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            if ($notice->getIssuedOn() > $this->receipts->today()) {
                $form->get('issuedOn')->addError(new FormError($this->translator->trans('association_admin_finances.violation_notice_future')));
            } else {
                $this->receipts->recordNotice($notice, $this->actor());

                return $this->redirectToRoute('app_admin_association_finances', ['_fragment' => 'exemption-notices']);
            }
        }

        return $this->render('@Association/admin/finances/notice.html.twig', [
            'active' => $this->active(),
            'form' => $form,
            'hasEarlier' => $hasEarlier,
            'adminTabs' => $this->getTabs(),
            'adminTop' => $this->formTop('association_admin_finances.title_new_notice', $this->back('app_admin_association_finances')),
        ]);
    }

    private function settingsForm(Organization $organization, bool $mayManage): FormInterface
    {
        $builder = $this
            ->createFormBuilder($organization, ['data_class' => Organization::class, 'disabled' => !$mayManage])
            ->add('postalAddress', TextareaType::class, [
                'label' => 'association_admin_finances.field_postal_address',
                'help' => 'association_admin_finances.help_postal_address',
                'required' => false,
                'attr' => ['rows' => 3],
            ])
            ->add('currency', TextType::class, [
                'label' => 'association_admin_finances.field_currency',
                'help' => 'association_admin_finances.help_currency',
                'constraints' => [new NotBlank(), new Regex('/^[A-Za-z]{3}$/')],
            ])
            ->add('creditorName', TextType::class, [
                'label' => 'association_admin_finances.field_creditor_name',
                'required' => false,
                'constraints' => [new Length(max: 70)],
            ])
            ->add('creditorId', TextType::class, [
                'label' => 'association_admin_finances.field_creditor_id',
                'help' => 'association_admin_finances.help_creditor_id',
                'required' => false,
                'constraints' => [new Length(max: 35)],
            ])
            ->add('iban', TextType::class, [
                'label' => 'association_admin_finances.field_iban',
                'required' => false,
                'constraints' => [new Iban()],
            ])
            ->add('bic', TextType::class, [
                'label' => 'association_admin_finances.field_bic',
                'required' => false,
                'constraints' => [new Bic()],
            ])
            ->add('referencePrefix', TextType::class, [
                'label' => 'association_admin_finances.field_reference_prefix',
                'help' => 'association_admin_finances.help_reference_prefix',
                'constraints' => [new NotBlank(), new Regex('/^[A-Za-z0-9]{1,12}$/')],
            ])
            ->add('preNotificationDays', IntegerType::class, [
                'label' => 'association_admin_finances.field_pre_notification_days',
                'help' => 'association_admin_finances.help_pre_notification_days',
                'constraints' => [new NotNull(), new Range(min: 1, max: Scheme::PRE_NOTIFICATION_DAYS)],
            ])
            ->add('onlineMandates', CheckboxType::class, [
                'label' => 'association_admin_finances.field_online_mandates',
                'help' => 'association_admin_finances.help_online_mandates',
                'required' => false,
            ])
            ->add('dunningLevels', IntegerType::class, [
                'label' => 'association_admin_finances.field_dunning_levels',
                'constraints' => [new NotNull(), new Range(min: 1, max: self::MAX_DUNNING_LEVELS)],
            ])
            ->add('dunningDays', IntegerType::class, [
                'label' => 'association_admin_finances.field_dunning_days',
                'help' => 'association_admin_finances.help_dunning_days',
                'constraints' => [new NotNull(), new Range(min: 1, max: 365)],
            ])
            ->add('machineReceiptsNotifiedOn', DateType::class, [
                'label' => 'association_admin_finances.field_machine_receipts',
                'help' => 'association_admin_finances.help_machine_receipts',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'html5' => false,
                'format' => 'yyyy-MM-dd',
                'required' => false,
            ]);
        foreach (range(1, self::MAX_DUNNING_LEVELS) as $level) {
            $builder->add('dunningFee' . $level, MoneyType::class, [
                ...$this->moneyOptions($organization, $this->translator->trans('association_admin_finances.field_dunning_fee', ['%level%' => $level]), false),
                'mapped' => false,
                'data' => $organization->dunningFeeFor($level),
            ]);
        }

        return $builder->getForm();
    }

    private function applySettings(FormInterface $form, Organization $organization): bool
    {
        $creditorId = $organization->getCreditorId();
        if ($creditorId !== null && $creditorId !== '') {
            $creditorId = strtoupper(str_replace(' ', '', $creditorId));
            $organization->setCreditorId($creditorId);
            if (!$this->scheme->isCreditorId($creditorId)) {
                $form->get('creditorId')->addError(new FormError($this->translator->trans('association_admin_finances.violation_creditor_id')));

                return false;
            }
        }
        $organization->setCurrency((string) $organization->getCurrency());
        $iban = $organization->getIban();
        $organization->setIban($iban === null || $iban === '' ? null : $this->iban->normalise($iban));
        $bic = $organization->getBic();
        $organization->setBic($bic === null || $bic === '' ? null : strtoupper($bic));
        $fees = [];
        foreach (range(1, self::MAX_DUNNING_LEVELS) as $level) {
            $fee = $form->get('dunningFee' . $level)->getData();
            $fees[] = is_int($fee) && $fee > 0 ? $fee : 0;
        }
        $organization->setDunningFees(array_slice($fees, 0, $organization->getDunningLevels()));

        return true;
    }

    private function top(Organization $organization): AdminTop
    {
        $info = [$this->heading($organization->getName())];
        $info[] = new AdminTopInfoHtml(
            $organization->collectsDebits()
                ? $this->tag('is-success', $this->translator->trans('association_admin_finances.tag_collects'))
                : $this->tag('is-light', $this->translator->trans('association_admin_finances.tag_no_collection')),
        );
        $actions = [];
        if ($this->isGranted(RegisterChecker::FINANCE_ATTRIBUTE)) {
            $actions[] = new AdminTopActionButton(
                label: $this->translator->trans('association_admin_finances.button_new_notice'),
                target: $this->generateUrl('app_admin_association_finances_notice'),
                icon: 'plus',
            );
        }

        return new AdminTop(info: $info, actions: $actions);
    }
}
