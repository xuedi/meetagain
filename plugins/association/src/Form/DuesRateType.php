<?php declare(strict_types=1);

namespace Plugin\Association\Form;

use Override;
use Plugin\Association\Entity\MembershipType;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\PositiveOrZero;
use Symfony\Component\Validator\Constraints\Range;

final class DuesRateType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('type', EntityType::class, [
            'label' => 'association_admin_dues.field_rate_type',
            'class' => MembershipType::class,
            'choice_translation_domain' => false,
            'choices' => $options['types'],
            'choice_label' => static fn(MembershipType $type): string => $type->getName(),
            'required' => false,
            'placeholder' => 'association_admin_dues.field_rate_type_none',
        ])->add('ageFrom', IntegerType::class, [
            'label' => 'association_admin_dues.field_age_from',
            'required' => false,
            'constraints' => [new Range(min: 0, max: 150)],
        ])->add('ageTo', IntegerType::class, [
            'label' => 'association_admin_dues.field_age_to',
            'required' => false,
            'constraints' => [new Range(min: 0, max: 150)],
        ])->add('amount', MoneyType::class, [
            'label' => 'association_admin_dues.field_rate_amount',
            'currency' => $options['currency'],
            'divisor' => 100,
            'input' => 'integer',
            'html5' => false,
            'required' => false,
            'constraints' => [new PositiveOrZero()],
        ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired(['types', 'currency']);
        $resolver->setAllowedTypes('types', 'array');
        $resolver->setAllowedTypes('currency', 'string');
    }
}
