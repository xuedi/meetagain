<?php declare(strict_types=1);

namespace Plugin\Association\Form;

use Override;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Jurisdiction\Registry;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

final class OrganizationType extends AbstractType
{
    public function __construct(
        private readonly Registry $rulebooks,
    ) {}

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'association_admin_organization.field_name',
                'constraints' => [new NotBlank(), new Length(max: 191)],
            ])
            ->add('seat', TextType::class, [
                'label' => 'association_admin_organization.field_seat',
                'required' => false,
                'constraints' => [new Length(max: 191)],
            ])
            ->add('registerCourt', TextType::class, [
                'label' => 'association_admin_organization.field_register_court',
                'required' => false,
                'constraints' => [new Length(max: 191)],
            ])
            ->add('registerNumber', TextType::class, [
                'label' => 'association_admin_organization.field_register_number',
                'help' => 'association_admin_organization.help_register_number',
                'required' => false,
                'constraints' => [new Length(max: 64)],
            ])
            ->add('jurisdiction', ChoiceType::class, [
                'label' => 'association_admin_organization.field_jurisdiction',
                'help' => 'association_admin_organization.help_jurisdiction',
                'choices' => $this->rulebooks->choices(),
            ])
            ->add('virtualEnabledOn', DateType::class, [
                'label' => 'association_admin_organization.field_virtual_enabled_on',
                'help' => 'association_admin_organization.help_virtual_enabled_on',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'html5' => false,
                'format' => 'yyyy-MM-dd',
                'required' => false,
            ])
            ->add('virtualEnabledBy', TextType::class, [
                'label' => 'association_admin_organization.field_virtual_enabled_by',
                'help' => 'association_admin_organization.help_virtual_enabled_by',
                'required' => false,
                'constraints' => [new Length(max: 191)],
            ])
            ->add('boardVirtualEnabledOn', DateType::class, [
                'label' => 'association_admin_organization.field_board_virtual_enabled_on',
                'help' => 'association_admin_organization.help_board_virtual_enabled_on',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'html5' => false,
                'format' => 'yyyy-MM-dd',
                'required' => false,
            ])
            ->add('boardVirtualEnabledBy', TextType::class, [
                'label' => 'association_admin_organization.field_virtual_enabled_by',
                'help' => 'association_admin_organization.help_board_virtual_enabled_by',
                'required' => false,
                'constraints' => [new Length(max: 191)],
            ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Organization::class]);
    }
}
