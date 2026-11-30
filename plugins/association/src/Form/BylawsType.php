<?php declare(strict_types=1);

namespace Plugin\Association\Form;

use Override;
use Plugin\Association\Entity\Bylaws;
use Plugin\Association\Jurisdiction\Parameters;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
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
                'constraints' => [new NotNull()],
            ])
            ->add('inForceOn', DateType::class, [
                'label' => 'association_admin_bylaws.field_in_force_on',
                'help' => 'association_admin_bylaws.help_in_force_on',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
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
            ]);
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
        );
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
