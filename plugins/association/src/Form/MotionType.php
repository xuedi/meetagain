<?php declare(strict_types=1);

namespace Plugin\Association\Form;

use Override;
use Plugin\Association\Entity\MotionKind;
use Plugin\Association\Service\MotionService;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;

final class MotionType extends AbstractType
{
    public const string CSRF_TOKEN_ID = 'association_motion';

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $namespace = $options['label_namespace'];
        $builder->add('kind', EnumType::class, [
            'label' => $namespace . '.field_kind',
            'help' => $namespace . '.help_kind',
            'class' => MotionKind::class,
            'choice_label' => static fn(MotionKind $kind): string => $kind->label(),
            'constraints' => [new NotNull()],
        ])->add('title', TextType::class, [
            'label' => $namespace . '.field_title',
            'constraints' => [new NotBlank(), new Length(max: MotionService::TITLE_MAX)],
        ])->add('wording', TextareaType::class, [
            'label' => $namespace . '.field_wording',
            'help' => $namespace . '.help_wording',
            'attr' => ['rows' => 5],
            'constraints' => [new NotBlank(), new Length(max: MotionService::TEXT_MAX)],
        ])->add('reasoning', TextareaType::class, [
            'label' => $namespace . '.field_reasoning',
            'help' => $namespace . '.help_reasoning',
            'required' => false,
            'attr' => ['rows' => 4],
            'constraints' => [new Length(max: MotionService::TEXT_MAX)],
        ]);
        if ($options['urgent']) {
            $builder->add('urgent', CheckboxType::class, [
                'label' => $namespace . '.field_urgent',
                'help' => $namespace . '.help_urgent',
                'required' => false,
            ]);
        }
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['csrf_token_id' => self::CSRF_TOKEN_ID, 'urgent' => false, 'label_namespace' => 'association_motions']);
        $resolver->setAllowedTypes('urgent', 'bool');
        $resolver->setAllowedTypes('label_namespace', 'string');
    }
}
