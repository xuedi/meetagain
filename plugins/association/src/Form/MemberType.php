<?php declare(strict_types=1);

namespace Plugin\Association\Form;

use DateTimeImmutable;
use Override;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\MembershipType;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Positive;

final class MemberType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('memberNumber', IntegerType::class, [
                'label' => 'association_admin_register.field_member_number',
                'constraints' => [new NotBlank(), new Positive()],
            ])
            ->add('firstName', TextType::class, [
                'label' => 'association_admin_register.field_first_name',
                'constraints' => [new NotBlank(), new Length(max: 191)],
            ])
            ->add('lastName', TextType::class, [
                'label' => 'association_admin_register.field_last_name',
                'constraints' => [new NotBlank(), new Length(max: 191)],
            ])
            ->add('email', EmailType::class, [
                'label' => 'association_admin_register.field_email',
                'required' => false,
                'constraints' => [new Email(), new Length(max: 191)],
            ])
            ->add('phone', TextType::class, [
                'label' => 'association_admin_register.field_phone',
                'required' => false,
                'constraints' => [new Length(max: 64)],
            ])
            ->add('street', TextType::class, [
                'label' => 'association_admin_register.field_street',
                'required' => false,
                'constraints' => [new Length(max: 191)],
            ])
            ->add('postalCode', TextType::class, [
                'label' => 'association_admin_register.field_postal_code',
                'required' => false,
                'constraints' => [new Length(max: 32)],
            ])
            ->add('city', TextType::class, [
                'label' => 'association_admin_register.field_city',
                'required' => false,
                'constraints' => [new Length(max: 191)],
            ])
            ->add('birthDate', DateType::class, [
                'label' => 'association_admin_register.field_birth_date',
                'help' => 'association_admin_register.help_birth_date',
                'mapped' => false,
                'data' => $options['birth_date'],
                'disabled' => !$options['edit_birth_date'],
                'required' => false,
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'html5' => false,
                'format' => 'yyyy-MM-dd',
            ])
            ->add('membershipType', EntityType::class, [
                'label' => 'association_admin_register.field_membership_type',
                'class' => MembershipType::class,
                'choice_translation_domain' => false,
                'choices' => $options['types'],
                'choice_label' => static fn(MembershipType $type): string => $type->getName(),
                'required' => false,
                'placeholder' => 'association_admin_register.field_membership_type_none',
            ])
            ->add('joinedOn', DateType::class, [
                'label' => 'association_admin_register.field_joined_on',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'html5' => false,
                'format' => 'yyyy-MM-dd',
                'constraints' => [new NotBlank()],
            ])
            ->add('listingConsentOn', DateType::class, [
                'label' => 'association_admin_register.field_listing_consent_on',
                'help' => 'association_admin_register.help_listing_consent_on',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'html5' => false,
                'format' => 'yyyy-MM-dd',
                'required' => false,
            ])
            ->add('photoConsentOn', DateType::class, [
                'label' => 'association_admin_register.field_photo_consent_on',
                'help' => 'association_admin_register.help_photo_consent_on',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'html5' => false,
                'format' => 'yyyy-MM-dd',
                'required' => false,
            ])
            ->add('publicationConsentOn', DateType::class, [
                'label' => 'association_admin_register.field_publication_consent_on',
                'help' => 'association_admin_register.help_publication_consent_on',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'html5' => false,
                'format' => 'yyyy-MM-dd',
                'required' => false,
            ])
            ->add('privacyNoticeGivenOn', DateType::class, [
                'label' => 'association_admin_register.field_privacy_notice_given_on',
                'help' => 'association_admin_register.help_privacy_notice_given_on',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'html5' => false,
                'format' => 'yyyy-MM-dd',
                'required' => false,
            ])
            ->add('payer', EntityType::class, [
                'label' => 'association_admin_register.field_payer',
                'help' => 'association_admin_register.help_payer',
                'class' => Member::class,
                'choice_translation_domain' => false,
                'choices' => $options['payers'],
                'choice_label' => static fn(Member $payer): string => sprintf('%d - %s', $payer->getMemberNumber(), $payer->getDisplayName()),
                'required' => false,
                'placeholder' => 'association_admin_register.field_payer_self',
            ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Member::class, 'birth_date' => null, 'edit_birth_date' => false]);
        $resolver->setRequired(['types', 'payers']);
        $resolver->setAllowedTypes('types', 'array');
        $resolver->setAllowedTypes('payers', 'array');
        $resolver->setAllowedTypes('birth_date', ['null', DateTimeImmutable::class]);
        $resolver->setAllowedTypes('edit_birth_date', 'bool');
    }
}
