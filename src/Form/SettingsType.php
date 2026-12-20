<?php declare(strict_types=1);

namespace App\Form;

use App\Repository\UserRepository;
use App\Service\Config\ConfigService;
use App\Service\Config\LanguageService;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Contracts\Translation\TranslatorInterface;

class SettingsType extends AbstractType
{
    public function __construct(
        private readonly ConfigService $configService,
        private readonly UserRepository $userRepo,
        private readonly LanguageService $languageService,
        private readonly TranslatorInterface $translator,
    ) {}

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $mailer = $this->configService->getMailerAddress();
        $builder
            ->add('url', TextType::class, [
                'label' => $this->translator->trans('admin_system_config.field_url'),
                'translation_domain' => false,
                'attr' => ['placeholder' => $this->configService->getUrl()],
                'data' => $this->configService->getUrl(),
            ])
            ->add('host', TextType::class, [
                'label' => $this->translator->trans('admin_system_config.field_host'),
                'translation_domain' => false,
                'attr' => ['placeholder' => $this->configService->getHost()],
                'data' => $this->configService->getHost(),
            ])
            ->add('senderName', TextType::class, [
                'label' => $this->translator->trans('admin_system_config.field_sender_name'),
                'translation_domain' => false,
                'attr' => ['placeholder' => $mailer->getName()],
                'data' => $mailer->getName(),
            ])
            ->add('senderEmail', EmailType::class, [
                'label' => $this->translator->trans('admin_system_config.field_sender_email'),
                'translation_domain' => false,
                'attr' => ['placeholder' => $mailer->getAddress()],
                'data' => $mailer->getAddress(),
                'constraints' => [
                    new Email(message: 'admin_system_config.validator_sender_email_format'),
                ],
            ])
            ->add('replyEmail', EmailType::class, [
                'label' => $this->translator->trans('admin_system_config.field_reply_email'),
                'translation_domain' => false,
                'required' => false,
                'data' => $this->configService->getReplyAddress()?->getAddress() ?? '',
                'help' => $this->translator->trans('admin_system_config.help_reply_email'),
                'constraints' => [
                    new Email(message: 'admin_system_config.validator_sender_email_format'),
                ],
            ])
            ->add('systemUser', ChoiceType::class, [
                'attr' => ['class' => 'is-fullwidth'],
                'label' => 'admin_system_config.field_system_user',
                'data' => $this->configService->getSystemUserId(),
                'choices' => $this->userRepo->getAllUserChoice(),
                'choice_translation_domain' => false,
            ]);

        foreach ($this->languageService->getEnabledCodes() as $locale) {
            foreach (ConfigService::FOOTER_COLUMN_DEFAULTS as $column => $defaultKey) {
                $builder->add($this->configService->footerTitleKey($column, $locale), TextType::class, [
                    'label' => false,
                    'translation_domain' => false,
                    'required' => false,
                    'data' => $this->configService->getFooterColumnTitle($column, $locale),
                    'attr' => ['placeholder' => $this->translator->trans($defaultKey, [], null, $locale)],
                ]);
            }
        }
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => null,
        ]);
    }
}
