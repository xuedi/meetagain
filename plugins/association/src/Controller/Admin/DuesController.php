<?php declare(strict_types=1);

namespace Plugin\Association\Controller\Admin;

use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\Actions\AdminTopActionButton;
use App\Admin\Top\Actions\AdminTopActionForm;
use App\Admin\Top\AdminTop;
use App\Admin\Top\Infos\AdminTopInfoHtml;
use DateTimeImmutable;
use Plugin\Association\Entity\AgeReference;
use Plugin\Association\Entity\BillingPeriod;
use Plugin\Association\Entity\DuesRate;
use Plugin\Association\Entity\DuesRun;
use Plugin\Association\Entity\DuesSchedule;
use Plugin\Association\Entity\MembershipType;
use Plugin\Association\Entity\ProRata;
use Plugin\Association\Entity\Resolution;
use Plugin\Association\Form\DuesRateType;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Service\ChargeService;
use Plugin\Association\Service\DuesService;
use Plugin\Association\Service\MinutesService;
use Plugin\Association\Service\NoticeService;
use Plugin\Association\Service\OrganizationService;
use Plugin\Association\Service\RegisterService;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/association/dues')]
#[IsGranted(RegisterChecker::FINANCE_READ_ATTRIBUTE)]
final class DuesController extends AbstractFinanceController implements AdminNavigationInterface, AdminTabsInterface
{
    private const int BLANK_RATE_ROWS = 3;

    public function __construct(
        TranslatorInterface $translator,
        OrganizationService $organizations,
        private readonly DuesService $dues,
        private readonly ChargeService $ledger,
        private readonly NoticeService $notices,
        private readonly RegisterService $register,
        private readonly MinutesService $minutes,
    ) {
        parent::__construct($translator, 'dues', $organizations);
    }

    #[Route('', name: 'app_admin_association_dues', methods: ['GET'])]
    public function list(): Response
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return $this->redirectToRoute('app_admin_association_organization');
        }

        $schedules = $this->dues->schedules($organization);
        $used = [];
        foreach ($schedules as $schedule) {
            $used[(int) $schedule->getId()] = $this->dues->isUsed($schedule);
        }
        $actions = [];
        if ($this->isGranted(RegisterChecker::FINANCE_ATTRIBUTE)) {
            $actions[] = new AdminTopActionButton(
                label: $this->translator->trans('association_admin_dues.button_new_schedule'),
                target: $this->generateUrl('app_admin_association_dues_schedule_new'),
                icon: 'plus',
            );
            if ($schedules !== []) {
                $actions[] = new AdminTopActionButton(
                    label: $this->translator->trans('association_admin_dues.button_new_run'),
                    target: $this->generateUrl('app_admin_association_dues_run_new'),
                    icon: 'play',
                );
            }
        }
        $inForce = $this->dues->inForceOn($organization, $this->dues->today());

        return $this->render('@Association/admin/dues/list.html.twig', [
            'active' => $this->active(),
            'schedules' => $schedules,
            'used' => $used,
            'inForce' => $inForce,
            'runs' => $this->dues->runs($organization),
            'adminTabs' => $this->getTabs(),
            'adminTop' => new AdminTop(info: [new AdminTopInfoHtml($this->summary(
                count($schedules),
                'association_admin_dues.summary_schedules',
            ))], actions: $actions),
        ]);
    }

    #[Route('/schedules/new', name: 'app_admin_association_dues_schedule_new', methods: ['GET', 'POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function newSchedule(Request $request): Response
    {
        return $this->scheduleForm($request, $this->dues->draftSchedule($this->organization()));
    }

    #[Route('/schedules/{id}', name: 'app_admin_association_dues_schedule', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function schedule(Request $request, int $id): Response
    {
        return $this->scheduleForm($request, $this->requireSchedule($id));
    }

    #[Route('/schedules/{id}/delete', name: 'app_admin_association_dues_schedule_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function deleteSchedule(Request $request, int $id): Response
    {
        $schedule = $this->requireSchedule($id);
        $this->requireToken($request, 'association_dues_schedule_delete' . $id);
        if (!$this->dues->deleteSchedule($schedule, $this->actor())) {
            $this->addFlash('error', 'association_admin_dues.flash_schedule_used');
        }

        return $this->redirectToRoute('app_admin_association_dues');
    }

    #[Route('/runs/new', name: 'app_admin_association_dues_run_new', methods: ['GET', 'POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function newRun(Request $request): Response
    {
        $organization = $this->organization();
        $choices = [];
        foreach ($this->dues->periodChoices($organization) as $period) {
            $label = sprintf('%s - %s', $period->start->format('Y-m-d'), $period->end->format('Y-m-d'));
            $choices[$label] = $period->key();
        }
        $form = $this
            ->createFormBuilder(['period' => null, 'dueOn' => null])
            ->add('period', ChoiceType::class, [
                'label' => 'association_admin_dues.field_period',
                'choices' => $choices,
                'choice_translation_domain' => false,
                'placeholder' => '',
                'constraints' => [new NotBlank()],
            ])
            ->add('dueOn', DateType::class, [
                'label' => 'association_admin_dues.field_due_on',
                'help' => 'association_admin_dues.help_due_on',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'html5' => false,
                'format' => 'yyyy-MM-dd',
                'constraints' => [new NotNull()],
            ])
            ->getForm();
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $start = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $form->get('period')->getData());
            $dueOn = $form->get('dueOn')->getData();
            if ($start !== false && $dueOn instanceof DateTimeImmutable) {
                $run = $this->dues->createRun($organization, $start, $dueOn, $this->actor());
                if ($run instanceof DuesRun) {
                    return $this->redirectToRoute('app_admin_association_dues_run', ['id' => $run->getId()]);
                }
                $form->addError(new FormError($run->trans($this->translator)));
            }
        }

        return $this->render('@Association/admin/dues/run_new.html.twig', [
            'active' => $this->active(),
            'form' => $form,
            'adminTabs' => $this->getTabs(),
            'adminTop' => $this->formTop('association_admin_dues.title_new_run', $this->back('app_admin_association_dues')),
        ]);
    }

    #[Route('/runs/{id}', name: 'app_admin_association_dues_run', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function run(int $id): Response
    {
        $run = $this->requireRun($id);
        $rows = $run->isIssued() ? [] : $this->dues->preview($run);
        $total = 0;
        $noRate = 0;
        foreach ($rows as $row) {
            $total += $row['excluded'] === null ? $row['quote']->amount + $row['admission'] : 0;
            $noRate += $row['quote']->hasRate() ? 0 : 1;
        }
        $charges = $run->isIssued() ? $this->ledger->rows($run->getOrganization(), $this->ledger->ofRun($run)) : [];
        foreach ($charges as $row) {
            $total += $row['charge']->getAmount();
        }
        $notices = $run->isIssued() ? $this->notices->forRun($run) : [];

        return $this->render('@Association/admin/dues/run.html.twig', [
            'active' => $this->active(),
            'run' => $run,
            'rows' => $rows,
            'charges' => $charges,
            'notices' => $notices,
            'total' => $total,
            'noRate' => $noRate,
            'adminTabs' => $this->getTabs(),
            'adminTop' => $this->runTop($run, $total, $noRate, count($notices)),
        ]);
    }

    #[Route('/runs/{id}/exclude/{member}', name: 'app_admin_association_dues_run_exclude', requirements: ['id' => '\d+', 'member' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function exclude(Request $request, int $id, int $member): Response
    {
        $run = $this->requireRun($id);
        $this->requireToken($request, 'association_dues_run_exclude' . $id . '_' . $member);
        $entry = $this->register->find($run->getOrganization(), $member);
        $reason = trim((string) $request->request->get('reason'));
        if ($entry === null || $reason === '') {
            $this->addFlash('error', 'association_admin_dues.flash_reason_required');
        } else {
            $this->dues->exclude($run, $entry, $reason);
        }

        return $this->redirectToRoute('app_admin_association_dues_run', ['id' => $id, '_fragment' => 'member-' . $member]);
    }

    #[Route('/runs/{id}/include/{member}', name: 'app_admin_association_dues_run_include', requirements: ['id' => '\d+', 'member' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function include(Request $request, int $id, int $member): Response
    {
        $run = $this->requireRun($id);
        $this->requireToken($request, 'association_dues_run_include' . $id . '_' . $member);
        $entry = $this->register->find($run->getOrganization(), $member);
        if ($entry !== null) {
            $this->dues->include($run, $entry);
        }

        return $this->redirectToRoute('app_admin_association_dues_run', ['id' => $id, '_fragment' => 'member-' . $member]);
    }

    #[Route('/runs/{id}/issue', name: 'app_admin_association_dues_run_issue', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function issue(Request $request, int $id): Response
    {
        $run = $this->requireRun($id);
        $this->requireToken($request, 'association_dues_run_issue' . $id);
        if ($this->dues->issue($run, $this->actor()) < 0) {
            $this->addFlash('error', 'association_admin_dues.flash_already_issued');
        }

        return $this->redirectToRoute('app_admin_association_dues_run', ['id' => $id]);
    }

    #[Route('/runs/{id}/notices', name: 'app_admin_association_dues_run_notices', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function sendNotices(Request $request, int $id): Response
    {
        $run = $this->requireRun($id);
        $this->requireToken($request, 'association_dues_run_notices' . $id);
        if ($run->isIssued()) {
            $counts = $this->notices->sendDuesNotices($run, $this->actor());
            $this->addFlash('success', $this->translator->trans('association_admin_dues.flash_notices_sent', [
                '%mailed%' => $counts['mailed'],
                '%letters%' => $counts['letters'],
            ]));
        }

        return $this->redirectToRoute('app_admin_association_dues_run', ['id' => $id]);
    }

    #[Route('/runs/{id}/delete', name: 'app_admin_association_dues_run_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function deleteRun(Request $request, int $id): Response
    {
        $run = $this->requireRun($id);
        $this->requireToken($request, 'association_dues_run_delete' . $id);
        $this->dues->deleteRun($run, $this->actor());

        return $this->redirectToRoute('app_admin_association_dues');
    }

    private function scheduleForm(Request $request, DuesSchedule $schedule): Response
    {
        $organization = $schedule->getOrganization();
        $used = $this->dues->isUsed($schedule);
        $types = $this->dues->rateTypes($organization, $schedule);
        $rateRows = [];
        foreach ($schedule->getRates() as $rate) {
            $rateRows[] = [
                'type' => $rate->getMembershipType(),
                'ageFrom' => $rate->getAgeFrom(),
                'ageTo' => $rate->getAgeTo(),
                'amount' => $rate->getAmount(),
            ];
        }
        for ($index = 0; $index < self::BLANK_RATE_ROWS && !$used; ++$index) {
            $rateRows[] = ['type' => null, 'ageFrom' => null, 'ageTo' => null, 'amount' => null];
        }
        $form = $this->buildScheduleForm($schedule, $rateRows, $types, !$this->mayManageFinances($request) || $used);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && !$used) {
            $this->applyRates($schedule, (array) $form->get('rates')->getData());
            $violations = $this->dues->scheduleViolations($schedule);
            $this->addErrors($form, $violations);
            if ($violations === []) {
                $this->dues->saveSchedule($schedule, $this->actor());

                return $this->redirectToRoute('app_admin_association_dues_schedule', ['id' => $schedule->getId()]);
            }
        }

        $title = $schedule->getId() === null ? $this->translator->trans('association_admin_dues.title_new_schedule') : $schedule->getLabel();
        $top = new AdminTop(info: [$this->heading($title)], actions: [$this->back('app_admin_association_dues')]);
        if ($used) {
            $top = new AdminTop(info: [
                ...$top->info,
                $this->tagInfo('is-light', 'association_admin_dues.tag_used'),
            ], actions: $top->actions);
        }

        return $this->render('@Association/admin/dues/schedule.html.twig', [
            'active' => $this->active(),
            'form' => $form,
            'schedule' => $schedule,
            'used' => $used,
            'withoutRate' => $schedule->getId() === null ? [] : $this->dues->typesWithoutRate($schedule),
            'adminTabs' => $this->getTabs(),
            'adminTop' => $top,
        ]);
    }

    /**
     * @param list<array{type: ?MembershipType, ageFrom: ?int, ageTo: ?int, amount: ?int}> $rateRows
     * @param list<MembershipType> $types
     */
    private function buildScheduleForm(DuesSchedule $schedule, array $rateRows, array $types, bool $disabled): FormInterface
    {
        $organization = $schedule->getOrganization();

        return $this
            ->createFormBuilder($schedule, ['data_class' => DuesSchedule::class, 'disabled' => $disabled])
            ->add('label', TextType::class, [
                'label' => 'association_admin_dues.field_label',
                'help' => 'association_admin_dues.help_label',
                'constraints' => [new NotBlank(), new Length(max: 191)],
            ])
            ->add('validFrom', DateType::class, [
                'label' => 'association_admin_dues.field_valid_from',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'html5' => false,
                'format' => 'yyyy-MM-dd',
                'constraints' => [new NotNull()],
            ])
            ->add('period', EnumType::class, [
                'label' => 'association_admin_dues.field_billing_period',
                'class' => BillingPeriod::class,
                'choice_label' => static fn(BillingPeriod $period): string => $period->label(),
            ])
            ->add('proRata', EnumType::class, [
                'label' => 'association_admin_dues.field_pro_rata',
                'help' => 'association_admin_dues.help_pro_rata',
                'class' => ProRata::class,
                'choice_label' => static fn(ProRata $proRata): string => $proRata->label(),
            ])
            ->add('ageReference', EnumType::class, [
                'label' => 'association_admin_dues.field_age_reference',
                'class' => AgeReference::class,
                'choice_label' => static fn(AgeReference $reference): string => $reference->label(),
            ])
            ->add('admissionFee', MoneyType::class, [
                ...$this->moneyOptions($organization, 'association_admin_dues.field_admission_fee'),
                'help' => 'association_admin_dues.help_admission_fee',
            ])
            ->add('resolution', EntityType::class, [
                'label' => 'association_admin_dues.field_resolution',
                'help' => 'association_admin_dues.help_resolution',
                'class' => Resolution::class,
                'choice_translation_domain' => false,
                'choices' => $organization->getId() === null ? [] : $this->minutes->register($organization, null, null, null),
                'choice_label' => static fn(Resolution $resolution): string => sprintf(
                    '%s - %s',
                    (string) $resolution->registerNumber(),
                    mb_substr($resolution->getWording(), 0, 80),
                ),
                'required' => false,
                'placeholder' => 'association_admin_dues.field_resolution_none',
            ])
            ->add('rates', CollectionType::class, [
                'label' => false,
                'mapped' => false,
                'data' => $rateRows,
                'entry_type' => DuesRateType::class,
                'entry_options' => ['types' => $types, 'currency' => $organization->getCurrency(), 'label' => false],
            ])
            ->getForm();
    }

    /**
     * @param array<array-key, mixed> $rows
     */
    private function applyRates(DuesSchedule $schedule, array $rows): void
    {
        foreach ($schedule->getRates() as $rate) {
            $schedule->removeRate($rate);
        }
        $position = 0;
        foreach ($rows as $row) {
            $type = is_array($row) ? $row['type'] ?? null : null;
            $amount = is_array($row) ? $row['amount'] ?? null : null;
            if (!$type instanceof MembershipType || !is_int($amount)) {
                continue;
            }
            $rate = new DuesRate($schedule, $type);
            $rate->setAgeFrom(is_int($row['ageFrom'] ?? null) ? $row['ageFrom'] : null);
            $rate->setAgeTo(is_int($row['ageTo'] ?? null) ? $row['ageTo'] : null);
            $rate->setAmount($amount);
            $rate->setPosition(++$position);
            $schedule->addRate($rate);
        }
    }

    private function runTop(DuesRun $run, int $total, int $noRate, int $noticeCount): AdminTop
    {
        $period = sprintf('%s - %s', $run->getPeriodStart()->format('Y-m-d'), $run->getPeriodEnd()->format('Y-m-d'));
        $info = [$this->heading($run->getSchedule()->getLabel(), $period)];
        $info[] = new AdminTopInfoHtml(
            $run->isIssued()
                ? $this->tag('is-success', $this->translator->trans('association_admin_dues.tag_issued'))
                : $this->tag('is-warning', $this->translator->trans('association_admin_dues.tag_draft')),
        );
        if ($noRate > 0) {
            $info[] = $this->tagInfo('is-warning', 'association_admin_dues.tag_no_rate', ['%count%' => $noRate]);
        }
        $actions = [];
        $id = (int) $run->getId();
        if ($this->isGranted(RegisterChecker::FINANCE_ATTRIBUTE)) {
            if (!$run->isIssued()) {
                $actions[] = new AdminTopActionForm(
                    label: $this->translator->trans('association_admin_dues.button_issue'),
                    target: $this->generateUrl('app_admin_association_dues_run_issue', ['id' => $id]),
                    csrfTokenId: 'association_dues_run_issue' . $id,
                    icon: 'check',
                    confirm: $this->translator->trans('association_admin_dues.confirm_issue'),
                );
                $actions[] = new AdminTopActionForm(
                    label: $this->translator->trans('global.button_delete'),
                    target: $this->generateUrl('app_admin_association_dues_run_delete', ['id' => $id]),
                    csrfTokenId: 'association_dues_run_delete' . $id,
                    icon: 'trash',
                    variant: 'is-danger',
                );
            } else {
                $actions[] = new AdminTopActionForm(
                    label: $this->translator->trans('association_admin_dues.button_send_notices'),
                    target: $this->generateUrl('app_admin_association_dues_run_notices', ['id' => $id]),
                    csrfTokenId: 'association_dues_run_notices' . $id,
                    icon: 'envelope',
                );
                if ($noticeCount > 0) {
                    $actions[] = new AdminTopActionButton(
                        label: $this->translator->trans('association_admin_dues.button_letters'),
                        target: $this->generateUrl('app_admin_association_charges_letters'),
                        icon: 'print',
                    );
                }
            }
        }
        $actions[] = $this->back('app_admin_association_dues');

        return new AdminTop(info: $info, actions: $actions);
    }

    private function requireSchedule(int $id): DuesSchedule
    {
        $schedule = $this->dues->findSchedule($this->organization(), $id);
        if ($schedule === null) {
            throw $this->createNotFoundException('Schedule not found in the current association.');
        }

        return $schedule;
    }

    private function requireRun(int $id): DuesRun
    {
        $run = $this->dues->findRun($this->organization(), $id);
        if ($run === null) {
            throw $this->createNotFoundException('Run not found in the current association.');
        }

        return $run;
    }
}
