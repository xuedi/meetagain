<?php declare(strict_types=1);

namespace Plugin\Association\Form;

use Override;
use Plugin\Association\Entity\Claim;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Positive;

final class ClaimType extends AbstractType
{
    public const string CSRF_TOKEN_ID = 'association_claim';

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('firstName', TextType::class, [
            'label' => 'association_membership.field_first_name',
            'constraints' => [new NotBlank(), new Length(max: 191)],
        ])->add('lastName', TextType::class, [
            'label' => 'association_membership.field_last_name',
            'constraints' => [new NotBlank(), new Length(max: 191)],
        ])->add('memberNumber', IntegerType::class, [
            'label' => 'association_membership.field_member_number',
            'help' => 'association_membership.help_member_number',
            'required' => false,
            'constraints' => [new Positive()],
        ])->add('note', TextareaType::class, [
            'label' => 'association_membership.field_note',
            'help' => 'association_membership.help_note',
            'required' => false,
            'constraints' => [new Length(max: Claim::NOTE_MAX_LENGTH)],
        ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['csrf_token_id' => self::CSRF_TOKEN_ID]);
    }
}
