<?php declare(strict_types=1);

namespace App\Form;

use App\DateFormat\Config;
use App\DateFormat\DateStyle;
use App\DateFormat\Kind;
use App\DateFormat\Styles;
use App\DateFormat\TimeStyle;
use App\Service\Config\LanguageTags;
use DateTimeImmutable;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

class DateStylesType extends AbstractType
{
    private const string SAMPLE = '2025-12-30 14:30';

    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly LanguageTags $languageTags,
    ) {}

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $record = $options['record'] instanceof Config ? $options['record'] : new Config();
        $inherited = $options['inherited'] instanceof Styles ? $options['inherited'] : null;
        $locale = $this->languageTags->intlLocale($this->translator->getLocale());
        $sample = new DateTimeImmutable(self::SAMPLE);

        $dateLabel = static fn(DateStyle $style): string => new Styles($style)->format($sample, Kind::Date, $locale);
        $timeLabel = static fn(TimeStyle $style): string => new Styles(time: $style)->format($sample, Kind::Time, $locale);

        $builder->add('date_style', EnumType::class, [
            'class' => DateStyle::class,
            'label' => $options['date_label'],
            'choice_label' => $dateLabel,
            'choice_translation_domain' => false,
            'data' => $record->dateStyle,
            'required' => $inherited === null,
            'placeholder' => $inherited === null ? false : $this->defaultLabel($options['default_label'], $inherited, Kind::Date, $locale),
            'attr' => ['class' => 'is-fullwidth'],
        ])->add('time_style', EnumType::class, [
            'class' => TimeStyle::class,
            'label' => $options['time_label'],
            'choice_label' => $timeLabel,
            'choice_translation_domain' => false,
            'data' => $record->timeStyle,
            'required' => $inherited === null,
            'placeholder' => $inherited === null ? false : $this->defaultLabel($options['default_label'], $inherited, Kind::Time, $locale),
            'attr' => ['class' => 'is-fullwidth'],
        ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => null,
            'record' => null,
            'inherited' => null,
            'date_label' => 'admin_system_config.field_date_style',
            'time_label' => 'admin_system_config.field_time_style',
            'default_label' => '',
        ]);
        $resolver->setAllowedTypes('record', ['null', Config::class]);
        $resolver->setAllowedTypes('inherited', ['null', Styles::class]);
        $resolver->setAllowedTypes('default_label', 'string');
    }

    private function defaultLabel(string $labelKey, Styles $inherited, Kind $kind, string $locale): TranslatableMessage
    {
        $example = $inherited->format(new DateTimeImmutable(self::SAMPLE), $kind, $locale);

        return new TranslatableMessage($labelKey, ['%example%' => $example]);
    }
}
