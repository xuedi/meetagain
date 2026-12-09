<?php declare(strict_types=1);

namespace Plugin\Association\Form;

use Override;
use Plugin\Association\Entity\Bylaws;
use Plugin\Association\Jurisdiction\BoardRules;
use Plugin\Association\Jurisdiction\InvitationChannel;
use Plugin\Association\Jurisdiction\Majority;
use Plugin\Association\Jurisdiction\MinorityRules;
use Plugin\Association\Jurisdiction\MinutesSigners;
use Plugin\Association\Jurisdiction\Parameters;
use Plugin\Association\Jurisdiction\Representation;
use Plugin\Association\Jurisdiction\VoteRules;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;

use function assert;

final class BylawsType extends AbstractType
{
    private const string FIELD_NOTICE_MONTHS = 'noticeMonths';
    private const string FIELD_END_OF_YEAR = 'endOfBusinessYearOnly';
    private const string FIELD_START_MONTH = 'businessYearStartMonth';
    private const string FIELD_START_DAY = 'businessYearStartDay';
    private const string FIELD_REPRESENTATION = 'representation';
    private const string FIELD_JOINT_SIGNATORIES = 'jointSignatories';
    private const string FIELD_TERM_HOLDOVER = 'termHoldover';
    private const string FIELD_ASSEMBLY_NOTICE_DAYS = 'assemblyNoticeDays';
    private const string FIELD_INVITATION_CHANNEL = 'invitationChannel';
    private const string FIELD_HYBRID_ALLOWED = 'hybridAllowed';
    private const string FIELD_VIRTUAL_ALLOWED = 'virtualAllowed';
    private const string FIELD_MOTION_DEADLINE_DAYS = 'motionDeadlineDays';
    private const string FIELD_URGENT_MOTIONS_ALLOWED = 'urgentMotionsAllowed';
    private const string FIELD_QUORUM_PERCENT = 'quorumPercent';
    private const string FIELD_PROXIES_PER_HOLDER = 'proxiesPerHolder';
    private const string FIELD_MINUTES_SIGNERS = 'minutesSigners';
    private const string FIELD_BOARD_NOTICE_DAYS = 'boardNoticeDays';
    private const string FIELD_BOARD_QUORUM_PERCENT = 'boardQuorumPercent';
    private const string FIELD_BOARD_MAJORITY = 'boardMajority';
    private const string FIELD_BOARD_VIRTUAL_ALLOWED = 'boardVirtualAllowed';
    private const string FIELD_BOARD_PAID = 'boardPaid';
    private const string FIELD_BOARD_MINUTES_SIGNERS = 'boardMinutesSigners';
    private const string FIELD_CIRCULAR_MAJORITY = 'circularMajority';
    private const string FIELD_CIRCULAR_QUORUM_PERCENT = 'circularQuorumPercent';
    private const string FIELD_CIRCULAR_MINIMUM_DAYS = 'circularMinimumDays';
    private const string FIELD_MINORITY_NUMERATOR = 'minorityNumerator';
    private const string FIELD_MINORITY_DENOMINATOR = 'minorityDenominator';
    private const string FIELD_MINORITY_TEXT_FORM = 'minorityTextForm';
    private const array MAJORITY_FIELDS = [
        'majorityOrdinary' => 'ordinary',
        'majorityProcedural' => 'procedural',
        'majorityBylaws' => 'bylaws',
        'majorityPurpose' => 'purpose',
        'majorityDissolution' => 'dissolution',
    ];

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $parameters = $options['parameters'];
        assert($parameters instanceof Parameters);

        $builder
            ->add('label', TextType::class, [
                'label' => 'association_admin_bylaws.field_label',
                'help' => 'association_admin_bylaws.help_label',
                'constraints' => [new NotBlank(), new Length(max: 191)],
            ])
            ->add('adoptedOn', DateType::class, [
                'label' => 'association_admin_bylaws.field_adopted_on',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'html5' => false,
                'format' => 'yyyy-MM-dd',
                'constraints' => [new NotNull()],
            ])
            ->add('inForceOn', DateType::class, [
                'label' => 'association_admin_bylaws.field_in_force_on',
                'help' => 'association_admin_bylaws.help_in_force_on',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'html5' => false,
                'format' => 'yyyy-MM-dd',
                'required' => false,
            ])
            ->add(self::FIELD_NOTICE_MONTHS, IntegerType::class, [
                'label' => 'association_admin_bylaws.field_notice_months',
                'help' => 'association_admin_bylaws.help_notice_months',
                'mapped' => false,
                'data' => $parameters->noticeMonths,
                'attr' => ['min' => 0],
                'constraints' => [new NotNull()],
            ])
            ->add(self::FIELD_END_OF_YEAR, CheckboxType::class, [
                'label' => 'association_admin_bylaws.field_end_of_business_year_only',
                'mapped' => false,
                'required' => false,
                'data' => $parameters->endOfBusinessYearOnly,
            ])
            ->add(self::FIELD_START_MONTH, ChoiceType::class, [
                'label' => 'association_admin_bylaws.field_business_year_start_month',
                'mapped' => false,
                'data' => $parameters->businessYearStartMonth,
                'choices' => $this->months(),
            ])
            ->add(self::FIELD_START_DAY, IntegerType::class, [
                'label' => 'association_admin_bylaws.field_business_year_start_day',
                'mapped' => false,
                'data' => $parameters->businessYearStartDay,
                'attr' => ['min' => 1, 'max' => 31],
                'constraints' => [new NotNull()],
            ])
            ->add(self::FIELD_REPRESENTATION, EnumType::class, [
                'label' => 'association_admin_bylaws.field_representation',
                'help' => 'association_admin_bylaws.help_representation',
                'class' => Representation::class,
                'choice_label' => static fn(Representation $representation): string => $representation->label(),
                'mapped' => false,
                'data' => $parameters->representation,
                'constraints' => [new NotNull()],
            ])
            ->add(self::FIELD_JOINT_SIGNATORIES, IntegerType::class, [
                'label' => 'association_admin_bylaws.field_joint_signatories',
                'help' => 'association_admin_bylaws.help_joint_signatories',
                'mapped' => false,
                'data' => $parameters->jointSignatories,
                'attr' => ['min' => 2],
                'constraints' => [new NotNull()],
            ])
            ->add(self::FIELD_TERM_HOLDOVER, CheckboxType::class, [
                'label' => 'association_admin_bylaws.field_term_holdover',
                'help' => 'association_admin_bylaws.help_term_holdover',
                'mapped' => false,
                'required' => false,
                'data' => $parameters->termHoldover,
            ])
            ->add(self::FIELD_ASSEMBLY_NOTICE_DAYS, IntegerType::class, [
                'label' => 'association_admin_bylaws.field_assembly_notice_days',
                'help' => 'association_admin_bylaws.help_assembly_notice_days',
                'mapped' => false,
                'required' => false,
                'data' => $parameters->assemblyNoticeDays,
                'attr' => ['min' => 0],
            ])
            ->add(self::FIELD_INVITATION_CHANNEL, EnumType::class, [
                'label' => 'association_admin_bylaws.field_invitation_channel',
                'help' => 'association_admin_bylaws.help_invitation_channel',
                'class' => InvitationChannel::class,
                'choice_label' => static fn(InvitationChannel $channel): string => $channel->label(),
                'mapped' => false,
                'data' => $parameters->invitationChannel,
                'constraints' => [new NotNull()],
            ])
            ->add(self::FIELD_HYBRID_ALLOWED, CheckboxType::class, [
                'label' => 'association_admin_bylaws.field_hybrid_allowed',
                'help' => 'association_admin_bylaws.help_hybrid_allowed',
                'mapped' => false,
                'required' => false,
                'data' => $parameters->hybridAllowed,
            ])
            ->add(self::FIELD_VIRTUAL_ALLOWED, CheckboxType::class, [
                'label' => 'association_admin_bylaws.field_virtual_allowed',
                'help' => 'association_admin_bylaws.help_virtual_allowed',
                'mapped' => false,
                'required' => false,
                'data' => $parameters->virtualAllowed,
            ])
            ->add(self::FIELD_MOTION_DEADLINE_DAYS, IntegerType::class, [
                'label' => 'association_admin_bylaws.field_motion_deadline_days',
                'help' => 'association_admin_bylaws.help_motion_deadline_days',
                'mapped' => false,
                'required' => false,
                'data' => $parameters->motionDeadlineDays,
                'attr' => ['min' => 0],
            ])
            ->add(self::FIELD_URGENT_MOTIONS_ALLOWED, CheckboxType::class, [
                'label' => 'association_admin_bylaws.field_urgent_motions_allowed',
                'help' => 'association_admin_bylaws.help_urgent_motions_allowed',
                'mapped' => false,
                'required' => false,
                'data' => $parameters->urgentMotionsAllowed,
            ])
            ->add(self::FIELD_QUORUM_PERCENT, IntegerType::class, [
                'label' => 'association_admin_bylaws.field_quorum_percent',
                'help' => 'association_admin_bylaws.help_quorum_percent',
                'mapped' => false,
                'required' => false,
                'data' => $parameters->votes->quorumPercent,
                'attr' => ['min' => 1, 'max' => 100],
            ]);
        foreach (self::MAJORITY_FIELDS as $field => $key) {
            $builder->add($field, EnumType::class, [
                'label' => 'association_admin_bylaws.field_majority_' . $key,
                'class' => Majority::class,
                'choice_label' => static fn(Majority $majority): string => $majority->label(),
                'mapped' => false,
                'data' => $parameters->votes->{$key},
                'constraints' => [new NotNull()],
            ]);
        }
        $builder->add(self::FIELD_PROXIES_PER_HOLDER, IntegerType::class, [
            'label' => 'association_admin_bylaws.field_proxies_per_holder',
            'help' => 'association_admin_bylaws.help_proxies_per_holder',
            'mapped' => false,
            'required' => false,
            'data' => $parameters->votes->proxiesPerHolder,
            'attr' => ['min' => 1],
        ]);
        $builder->add(self::FIELD_MINUTES_SIGNERS, EnumType::class, [
            'label' => 'association_admin_bylaws.field_minutes_signers',
            'help' => 'association_admin_bylaws.help_minutes_signers',
            'class' => MinutesSigners::class,
            'choice_label' => static fn(MinutesSigners $signers): string => $signers->label(),
            'mapped' => false,
            'data' => $parameters->minutesSigners,
            'constraints' => [new NotNull()],
        ]);
        $this->addBoardFields($builder, $parameters);
        $this->addCircularFields($builder, $parameters);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Bylaws::class]);
        $resolver->setRequired('parameters');
        $resolver->setAllowedTypes('parameters', Parameters::class);
    }

    public function read(FormInterface $form): Parameters
    {
        return new Parameters(
            noticeMonths: (int) $form->get(self::FIELD_NOTICE_MONTHS)->getData(),
            endOfBusinessYearOnly: (bool) $form->get(self::FIELD_END_OF_YEAR)->getData(),
            businessYearStartMonth: (int) $form->get(self::FIELD_START_MONTH)->getData(),
            businessYearStartDay: (int) $form->get(self::FIELD_START_DAY)->getData(),
            representation: $this->representation($form),
            jointSignatories: (int) $form->get(self::FIELD_JOINT_SIGNATORIES)->getData(),
            termHoldover: (bool) $form->get(self::FIELD_TERM_HOLDOVER)->getData(),
            assemblyNoticeDays: $this->days($form, self::FIELD_ASSEMBLY_NOTICE_DAYS),
            invitationChannel: $this->invitationChannel($form),
            hybridAllowed: (bool) $form->get(self::FIELD_HYBRID_ALLOWED)->getData(),
            virtualAllowed: (bool) $form->get(self::FIELD_VIRTUAL_ALLOWED)->getData(),
            motionDeadlineDays: $this->days($form, self::FIELD_MOTION_DEADLINE_DAYS),
            urgentMotionsAllowed: (bool) $form->get(self::FIELD_URGENT_MOTIONS_ALLOWED)->getData(),
            votes: new VoteRules(
                quorumPercent: $this->days($form, self::FIELD_QUORUM_PERCENT),
                ordinary: $this->majority($form, 'majorityOrdinary', Majority::Simple),
                procedural: $this->majority($form, 'majorityProcedural', Majority::Simple),
                bylaws: $this->majority($form, 'majorityBylaws', Majority::ThreeQuarters),
                purpose: $this->majority($form, 'majorityPurpose', Majority::AllMembers),
                dissolution: $this->majority($form, 'majorityDissolution', Majority::ThreeQuarters),
                proxiesPerHolder: $this->days($form, self::FIELD_PROXIES_PER_HOLDER),
                boardQuorumPercent: $this->days($form, self::FIELD_BOARD_QUORUM_PERCENT),
                board: $this->majority($form, self::FIELD_BOARD_MAJORITY, Majority::Simple),
                circular: $this->majority($form, self::FIELD_CIRCULAR_MAJORITY, Majority::AllMembers),
                circularQuorumPercent: $this->days($form, self::FIELD_CIRCULAR_QUORUM_PERCENT),
            ),
            minutesSigners: $this->minutesSigners($form, self::FIELD_MINUTES_SIGNERS),
            board: new BoardRules(
                noticeDays: $this->days($form, self::FIELD_BOARD_NOTICE_DAYS),
                virtualAllowed: (bool) $form->get(self::FIELD_BOARD_VIRTUAL_ALLOWED)->getData(),
                minutesSigners: $this->minutesSigners($form, self::FIELD_BOARD_MINUTES_SIGNERS),
                paid: (bool) $form->get(self::FIELD_BOARD_PAID)->getData(),
            ),
            circularMinimumDays: $this->days($form, self::FIELD_CIRCULAR_MINIMUM_DAYS),
            minority: new MinorityRules(
                numerator: (int) $form->get(self::FIELD_MINORITY_NUMERATOR)->getData(),
                denominator: (int) $form->get(self::FIELD_MINORITY_DENOMINATOR)->getData(),
                textForm: (bool) $form->get(self::FIELD_MINORITY_TEXT_FORM)->getData(),
            ),
        );
    }

    private function addBoardFields(FormBuilderInterface $builder, Parameters $parameters): void
    {
        $builder
            ->add(self::FIELD_BOARD_NOTICE_DAYS, IntegerType::class, [
                'label' => 'association_admin_bylaws.field_board_notice_days',
                'help' => 'association_admin_bylaws.help_board_notice_days',
                'mapped' => false,
                'required' => false,
                'data' => $parameters->board->noticeDays,
                'attr' => ['min' => 0],
            ])
            ->add(self::FIELD_BOARD_QUORUM_PERCENT, IntegerType::class, [
                'label' => 'association_admin_bylaws.field_board_quorum_percent',
                'help' => 'association_admin_bylaws.help_board_quorum_percent',
                'mapped' => false,
                'required' => false,
                'data' => $parameters->votes->boardQuorumPercent,
                'attr' => ['min' => 1, 'max' => 100],
            ])
            ->add(self::FIELD_BOARD_MAJORITY, EnumType::class, [
                'label' => 'association_admin_bylaws.field_board_majority',
                'class' => Majority::class,
                'choice_label' => static fn(Majority $majority): string => $majority->label(),
                'mapped' => false,
                'data' => $parameters->votes->board,
                'constraints' => [new NotNull()],
            ])
            ->add(self::FIELD_BOARD_VIRTUAL_ALLOWED, CheckboxType::class, [
                'label' => 'association_admin_bylaws.field_board_virtual_allowed',
                'help' => 'association_admin_bylaws.help_board_virtual_allowed',
                'mapped' => false,
                'required' => false,
                'data' => $parameters->board->virtualAllowed,
            ])
            ->add(self::FIELD_BOARD_MINUTES_SIGNERS, EnumType::class, [
                'label' => 'association_admin_bylaws.field_board_minutes_signers',
                'class' => MinutesSigners::class,
                'choice_label' => static fn(MinutesSigners $signers): string => $signers->label(),
                'mapped' => false,
                'data' => $parameters->board->minutesSigners,
                'constraints' => [new NotNull()],
            ])
            ->add(self::FIELD_BOARD_PAID, CheckboxType::class, [
                'label' => 'association_admin_bylaws.field_board_paid',
                'help' => 'association_admin_bylaws.help_board_paid',
                'mapped' => false,
                'required' => false,
                'data' => $parameters->board->paid,
            ]);
    }

    private function addCircularFields(FormBuilderInterface $builder, Parameters $parameters): void
    {
        $builder
            ->add(self::FIELD_CIRCULAR_MAJORITY, EnumType::class, [
                'label' => 'association_admin_bylaws.field_circular_majority',
                'help' => 'association_admin_bylaws.help_circular_majority',
                'class' => Majority::class,
                'choice_label' => static fn(Majority $majority): string => $majority->label(),
                'mapped' => false,
                'data' => $parameters->votes->circular,
                'constraints' => [new NotNull()],
            ])
            ->add(self::FIELD_CIRCULAR_QUORUM_PERCENT, IntegerType::class, [
                'label' => 'association_admin_bylaws.field_circular_quorum_percent',
                'help' => 'association_admin_bylaws.help_circular_quorum_percent',
                'mapped' => false,
                'required' => false,
                'data' => $parameters->votes->circularQuorumPercent,
                'attr' => ['min' => 1, 'max' => 100],
            ])
            ->add(self::FIELD_CIRCULAR_MINIMUM_DAYS, IntegerType::class, [
                'label' => 'association_admin_bylaws.field_circular_minimum_days',
                'help' => 'association_admin_bylaws.help_circular_minimum_days',
                'mapped' => false,
                'required' => false,
                'data' => $parameters->circularMinimumDays,
                'attr' => ['min' => 0],
            ])
            ->add(self::FIELD_MINORITY_NUMERATOR, IntegerType::class, [
                'label' => 'association_admin_bylaws.field_minority_numerator',
                'mapped' => false,
                'data' => $parameters->minority->numerator,
                'attr' => ['min' => 1],
                'constraints' => [new NotNull()],
            ])
            ->add(self::FIELD_MINORITY_DENOMINATOR, IntegerType::class, [
                'label' => 'association_admin_bylaws.field_minority_denominator',
                'help' => 'association_admin_bylaws.help_minority_share',
                'mapped' => false,
                'data' => $parameters->minority->denominator,
                'attr' => ['min' => 1],
                'constraints' => [new NotNull()],
            ])
            ->add(self::FIELD_MINORITY_TEXT_FORM, CheckboxType::class, [
                'label' => 'association_admin_bylaws.field_minority_text_form',
                'help' => 'association_admin_bylaws.help_minority_text_form',
                'mapped' => false,
                'required' => false,
                'data' => $parameters->minority->textForm,
            ]);
    }

    private function majority(FormInterface $form, string $field, Majority $fallback): Majority
    {
        $majority = $form->get($field)->getData();

        return $majority instanceof Majority ? $majority : $fallback;
    }

    private function minutesSigners(FormInterface $form, string $field): MinutesSigners
    {
        $signers = $form->get($field)->getData();

        return $signers instanceof MinutesSigners ? $signers : MinutesSigners::ChairAndMinuteTaker;
    }

    private function days(FormInterface $form, string $field): ?int
    {
        $days = $form->get($field)->getData();

        return $days === null ? null : (int) $days;
    }

    private function invitationChannel(FormInterface $form): InvitationChannel
    {
        $channel = $form->get(self::FIELD_INVITATION_CHANNEL)->getData();

        return $channel instanceof InvitationChannel ? $channel : InvitationChannel::TextForm;
    }

    private function representation(FormInterface $form): Representation
    {
        $representation = $form->get(self::FIELD_REPRESENTATION)->getData();

        return $representation instanceof Representation ? $representation : Representation::Majority;
    }

    /**
     * @return array<string, int>
     */
    private function months(): array
    {
        $months = [];
        foreach (range(1, 12) as $month) {
            $months['association_admin_bylaws.month_' . $month] = $month;
        }

        return $months;
    }
}
