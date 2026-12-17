<?php declare(strict_types=1);

namespace App\Form;

use App\Enum\ImageReportReason;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ReportImageType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('reported', ChoiceType::class, [
            'label' => 'report.label_reason',
            'choices' => ImageReportReason::getChoices(),
        ])->add('remarks', TextareaType::class, [
            'label' => 'report.label_remarks',
            'required' => false,
            'attr' => [
                'rows' => 4,
                'placeholder' => 'report.placeholder_remarks',
            ],
        ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([]);
    }
}
