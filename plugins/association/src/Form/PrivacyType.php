<?php declare(strict_types=1);

namespace Plugin\Association\Form;

use Override;
use Plugin\Association\Entity\Organization;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\Range;

final class PrivacyType extends AbstractType
{
    public const int MAX_RETENTION_YEARS = 10;
    public const int TEXT_MAX_LENGTH = 2000;

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        foreach ([
            'privacyContact' => 'privacy_contact',
            'dataProtectionOfficer' => 'data_protection_officer',
            'recipients' => 'recipients',
            'technicalMeasures' => 'technical_measures',
        ] as $field => $key) {
            $builder->add($field, TextareaType::class, [
                'label' => 'association_admin_privacy.field_' . $key,
                'help' => 'association_admin_privacy.help_' . $key,
                'required' => false,
                'attr' => ['rows' => 3],
                'constraints' => [new Length(max: self::TEXT_MAX_LENGTH)],
            ]);
        }
        $builder->add('formerRetentionYears', IntegerType::class, [
            'label' => 'association_admin_privacy.field_retention_years',
            'help' => 'association_admin_privacy.help_retention_years',
            'required' => false,
            'constraints' => [new Range(min: 0, max: self::MAX_RETENTION_YEARS)],
        ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Organization::class]);
    }
}
