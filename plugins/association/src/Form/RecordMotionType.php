<?php declare(strict_types=1);

namespace Plugin\Association\Form;

use Override;
use Plugin\Association\Entity\Assembly;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\MotionChannel;
use Plugin\Association\Entity\MotionKind;
use Plugin\Association\Service\MotionService;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;

final class RecordMotionType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('member', ChoiceType::class, [
                'label' => 'association_admin_motions.field_member',
                'choices' => $options['members'],
                'choice_value' => static fn(?Member $member): string => $member === null ? '' : (string) $member->getId(),
                'choice_label' => static fn(Member $member): string => sprintf('%d - %s', $member->getMemberNumber(), $member->getDisplayName()),
                'choice_translation_domain' => false,
                'placeholder' => 'association_admin_motions.placeholder_member',
                'constraints' => [new NotNull()],
            ])
            ->add('assembly', ChoiceType::class, [
                'label' => 'association_admin_motions.field_assembly',
                'help' => 'association_admin_motions.help_assembly',
                'choices' => $options['assemblies'],
                'choice_value' => static fn(?Assembly $assembly): string => $assembly === null ? '' : (string) $assembly->getId(),
                'choice_label' => static fn(Assembly $assembly): string => $assembly->getTitle(),
                'choice_translation_domain' => false,
                'placeholder' => 'association_admin_motions.placeholder_inbox',
                'required' => false,
            ])
            ->add('channel', EnumType::class, [
                'label' => 'association_admin_motions.field_channel',
                'class' => MotionChannel::class,
                'choices' => [MotionChannel::Letter, MotionChannel::Email, MotionChannel::Meeting],
                'choice_label' => static fn(MotionChannel $channel): string => $channel->label(),
                'constraints' => [new NotNull()],
            ])
            ->add('receivedOn', DateType::class, [
                'label' => 'association_admin_motions.field_received_on',
                'help' => 'association_admin_motions.help_received_on',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'html5' => false,
                'format' => 'yyyy-MM-dd',
                'constraints' => [new NotNull()],
            ])
            ->add('kind', EnumType::class, [
                'label' => 'association_admin_motions.field_kind',
                'help' => 'association_admin_motions.help_kind',
                'class' => MotionKind::class,
                'choice_label' => static fn(MotionKind $kind): string => $kind->label(),
                'constraints' => [new NotNull()],
            ])
            ->add('urgent', CheckboxType::class, [
                'label' => 'association_admin_motions.field_urgent',
                'help' => 'association_admin_motions.help_urgent',
                'required' => false,
            ])
            ->add('title', TextType::class, [
                'label' => 'association_admin_motions.field_title',
                'constraints' => [new NotBlank(), new Length(max: MotionService::TITLE_MAX)],
            ])
            ->add('wording', TextareaType::class, [
                'label' => 'association_admin_motions.field_wording',
                'attr' => ['rows' => 5],
                'constraints' => [new NotBlank(), new Length(max: MotionService::TEXT_MAX)],
            ])
            ->add('reasoning', TextareaType::class, [
                'label' => 'association_admin_motions.field_reasoning',
                'required' => false,
                'attr' => ['rows' => 4],
                'constraints' => [new Length(max: MotionService::TEXT_MAX)],
            ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired(['members', 'assemblies']);
        $resolver->setAllowedTypes('members', 'array');
        $resolver->setAllowedTypes('assemblies', 'array');
    }
}
