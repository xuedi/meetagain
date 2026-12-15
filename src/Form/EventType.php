<?php declare(strict_types=1);

namespace App\Form;

use App\Entity\Event;
use App\Entity\Host;
use App\Enum\EventInterval;
use App\Enum\EventStatus;
use App\Enum\EventType as EventTypeEnum;
use App\Event\LocationChoiceService;
use App\Filter\Admin\Host\AdminHostListFilterService;
use App\Filter\Admin\Location\AdminLocationListFilterService;
use App\Repository\EventTranslationRepository;
use App\Repository\HostRepository;
use App\Repository\LocationRepository;
use App\Service\Config\LanguageService;
use App\Service\Media\ImageService;
use Override;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Image;
use Symfony\Contracts\Translation\TranslatorInterface;

class EventType extends AbstractType
{
    private const int SNIPPET_MIN = 110;
    private const int SNIPPET_MAX = 160;
    private const int START_FORMAT_LENGTH = 16;

    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly LanguageService $languageService,
        private readonly EventTranslationRepository $eventTransRepo,
        private readonly AdminLocationListFilterService $locationFilterService,
        private readonly LocationRepository $locationRepository,
        private readonly LocationChoiceService $locationChoices,
        private readonly AdminHostListFilterService $hostFilterService,
        private readonly HostRepository $hostRepository,
    ) {}

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $event = $options['data'] ?? null;
        $builder
            ->add('initial', HiddenType::class, [
                'data' => true,
            ])
            ->add('status', EnumType::class, [
                'class' => EventStatus::class,
                'label' => $this->translator->trans('admin_event.form_label_status'),
                'choices' => EventStatus::getChoices($this->translator),
            ])
            ->add('featured', ChoiceType::class, [
                'label' => $this->translator->trans('admin_event.form_label_featured'),
                'choices' => [
                    $this->translator->trans('shared.toggle_yes') => true,
                    $this->translator->trans('shared.toggle_no') => false,
                ],
            ])
            ->add('externalRsvp', IntegerType::class, [
                'label' => $this->translator->trans('admin_event.form_label_external_rsvp'),
                'help' => $this->translator->trans('admin_event.form_help_external_rsvp'),
                'required' => false,
                'empty_data' => '0',
                'attr' => ['min' => 0],
            ])
            ->add('start', DateTimeType::class, [
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
            ])
            ->add('stop', DateTimeType::class, [
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
            ])
            ->add('seriesRule', EnumType::class, [
                'class' => EventInterval::class,
                'label' => $this->translator->trans('admin_event.form_label_recurring'),
                'choices' => EventInterval::getChoices($this->translator),
                'placeholder' => $this->translator->trans('admin_event.form_placeholder_non_recurring'),
                'required' => false,
                'expanded' => false,
                'multiple' => false,
                'mapped' => false,
                'data' => $event?->getSeries()?->getRule(),
                'attr' => ['class' => 'is-fullwidth'],
            ])
            ->add('customRuleSpec', HiddenType::class, [
                'required' => false,
                'mapped' => false,
                'data' => $event?->getSeries()?->getRuleSpec(),
            ])
            ->add('seriesName', TextType::class, [
                'label' => $this->translator->trans('admin_event.form_label_series_name'),
                'required' => false,
                'mapped' => false,
                'data' => $event?->getSeries()?->getName(),
                'attr' => ['placeholder' => $this->translator->trans('admin_event.form_placeholder_series_name')],
            ])
            ->add('type', EnumType::class, [
                'class' => EventTypeEnum::class,
                'label' => $this->translator->trans('admin_event.form_label_type'),
                'placeholder' => $this->translator->trans('admin_event.form_placeholder_types'),
                'attr' => ['class' => 'is-fullwidth'],
                'required' => false,
                'expanded' => false,
                'multiple' => false,
            ])
            ->add('location', ChoiceType::class, [
                'label' => $this->translator->trans('admin_event.form_label_location'),
                'required' => false,
                'mapped' => false,
                'choices' => $this->locationChoices($event),
                'choice_translation_domain' => false,
                'placeholder' => $this->translator->trans('admin_event.form_placeholder_online'),
                'attr' => ['class' => 'is-fullwidth'],
            ])
            ->add('onlineUrl', UrlType::class, [
                'label' => $this->translator->trans('admin_event.form_label_online_url'),
                'help' => $this->translator->trans('admin_event.form_help_online_url'),
                'required' => false,
                'default_protocol' => 'https',
                'attr' => [
                    'maxlength' => Event::ONLINE_URL_MAX_LENGTH,
                    'placeholder' => 'https://',
                ],
            ])
            ->add('ballotTerms', BallotTermsType::class, [
                'notice' => $this->venueBallotNotice(),
            ])
            ->add('host', EntityType::class, [
                'class' => Host::class,
                'choice_label' => 'name',
                'label' => $this->translator->trans('admin_event.form_label_hosts'),
                'expanded' => true,
                'multiple' => true,
                'mapped' => false,
                'query_builder' => function () {
                    $filterResult = $this->hostFilterService->getHostIdFilter();

                    return $this->hostRepository->createQueryBuilderForAdmin($filterResult->getHostIds());
                },
            ])
            ->add('image', FileType::class, [
                'mapped' => false,
                'required' => false,
                'label' => $this->translator->trans('admin_event.form_label_preview_image'),
                'constraints' => [
                    new Image(
                        maxSize: '5000k',
                        mimeTypes: ImageService::ACCEPTED_MIME_TYPES,
                        maxPixels: ImageService::MAX_PIXELS,
                        maxWidth: ImageService::MAX_EDGE,
                        maxHeight: ImageService::MAX_EDGE,
                        mimeTypesMessage: $this->translator->trans('admin_event.form_image_mime_error'),
                    ),
                ],
            ])
            ->add('allFollowing', CheckboxType::class, [
                'label' => false,
                'data' => false,
                'mapped' => false,
                'required' => false,
            ]);

        $eventId = $event?->getId();
        if (null !== $eventId) {
            foreach ($this->languageService->getAdminFilteredEnabledCodes() as $languageCode) {
                $translation = $this->eventTransRepo->findOneBy(['event' => $eventId, 'language' => $languageCode]);
                $builder->add("title-{$languageCode}", TextType::class, [
                    'label' => $this->translator->trans('admin_event.form_label_title', ['%locale%' => $languageCode]),
                    'data' => $translation?->getTitle() ?? '',
                    'mapped' => false,
                    'required' => false,
                ]);
                $builder->add("description-{$languageCode}", TextareaType::class, [
                    'label' => $this->translator->trans('admin_event.form_label_description', [
                        '%locale%' => $languageCode,
                    ]),
                    'data' => $translation?->getDescription() ?? '',
                    'mapped' => false,
                    'required' => false,
                    'attr' => ['rows' => 15, 'data-rich' => 'true'],
                ]);
                $builder->add("teaser-{$languageCode}", TextareaType::class, [
                    'label' => $this->translator->trans('admin_event.form_label_teaser', ['%locale%' => $languageCode]),
                    'data' => $translation?->getTeaser() ?? '',
                    'mapped' => false,
                    'required' => false,
                    'attr' => ['rows' => 2],
                ]);
                $builder->add("metaDescription-{$languageCode}", TextareaType::class, [
                    'label' => $this->translator->trans('admin_event.form_label_search_snippet', [
                        '%locale%' => $languageCode,
                    ]),
                    'data' => $translation?->getMetaDescription() ?? '',
                    'mapped' => false,
                    'required' => false,
                    'help' => $this->translator->trans('admin_event.help_search_snippet', [
                        '%min%' => self::SNIPPET_MIN,
                        '%max%' => self::SNIPPET_MAX,
                    ]),
                    'attr' => [
                        'rows' => 2,
                        'data-snippet-meter' => $this->translator->trans('admin_event.snippet_meter'),
                        'data-snippet-meter-empty' => $this->translator->trans('admin_event.snippet_meter_empty'),
                        'data-snippet-reserved' => $this->snippetSuffixLength($languageCode),
                        'data-snippet-min' => self::SNIPPET_MIN,
                        'data-snippet-max' => self::SNIPPET_MAX,
                    ],
                ]);
            }
        }
    }

    private function snippetSuffixLength(string $languageCode): int
    {
        $label = $this->translator->trans('events.meta_description_meeting_at', [], null, $languageCode);

        return mb_strlen(' - ' . $label . ' ') + self::START_FORMAT_LENGTH;
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Event::class,
        ]);
    }

    private function venueBallotNotice(): ?string
    {
        $venues = $this->locationRepository->findAllForAdmin($this->locationFilterService->getLocationIdFilter()->getLocationIds());

        return count($venues) === 1 ? $this->translator->trans('admin_event.venue_ballot_single_notice') : null;
    }

    /**
     * @return array<string, string>
     */
    private function locationChoices(?Event $event): array
    {
        $choices = [];
        $visible = $this->locationRepository->findAllForAdmin($this->locationFilterService->getLocationIdFilter()->getLocationIds());
        foreach ($visible as $location) {
            $choices[(string) $location->getName()] = (string) $location->getId();
        }

        foreach ($this->locationChoices->availableFor($event) as $provider) {
            $choices[$this->translator->trans($provider->getLabelKey())] = $provider->getValue();
        }

        return $choices;
    }
}
