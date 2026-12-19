<?php declare(strict_types=1);

namespace App\Form;

use App\Entity\Cms;
use App\Enum\MenuLocation;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;

class CmsType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('slug', TextType::class, [
            'label' => false,
        ])->add('published', ChoiceType::class, [
            'label' => false,
            'choices' => [
                'admin_cms.status_published' => 1,
                'admin_cms.status_draft' => 0,
            ],
        ]);

        if ($options['is_admin']) {
            $builder->add('locked', ChoiceType::class, [
                'label' => false,
                'choices' => [
                    'admin_cms.status_locked' => 1,
                    'admin_cms.status_normal' => 0,
                ],
                'help' => 'admin_cms.status_locked_help',
            ])->add('emailFooter', CheckboxType::class, [
                'label' => 'admin_cms.email_footer',
                'required' => false,
                'help' => 'admin_cms.email_footer_help',
            ]);
        }

        $builder->add('pageTitle', TextType::class, [
            'label' => 'admin_cms.field_page_title',
            'required' => false,
            'mapped' => false,
            'help' => 'admin_cms.field_page_title_help',
        ])->add('linkName', TextType::class, [
            'label' => 'admin_cms.field_link_name',
            'required' => false,
            'mapped' => false,
            'help' => 'admin_cms.field_link_name_help',
        ]);

        $builder->add('menuLocations', ChoiceType::class, [
            'label' => 'admin_cms.field_menu_locations',
            'choices' => MenuLocation::getChoices(),
            'multiple' => true,
            'expanded' => true,
            'required' => false,
            'mapped' => false,
        ]);

        $builder->addEventListener(FormEvents::POST_SET_DATA, static function (FormEvent $event) use ($options): void {
            $cms = $event->getData();
            if (!$cms instanceof Cms) {
                return;
            }

            $locale = $options['edit_locale'];
            $form = $event->getForm();

            $values = [];
            foreach ($cms->getMenuLocations() as $ml) {
                $values[] = $ml->getLocation()?->value;
            }
            $form->get('menuLocations')->setData($values);

            $form->get('pageTitle')->setData($cms->getPageTitle($locale));
            $form->get('linkName')->setData($cms->getLinkName($locale));
        });

        $builder->addEventListener(FormEvents::POST_SUBMIT, static function (FormEvent $event) use ($options): void {
            $cms = $event->getData();
            $form = $event->getForm();
            if (!$cms instanceof Cms) {
                return;
            }

            $locale = $options['edit_locale'];

            if ($form->get('menuLocations')->isSubmitted()) {
                $locations = [];
                foreach ($form->get('menuLocations')->getData() ?? [] as $value) {
                    $locations[] = MenuLocation::from($value);
                }
                $cms->setMenuLocations($locations);
            }

            $cms->setPageTitle($locale, $form->get('pageTitle')->getData());
            $cms->setLinkName($locale, $form->get('linkName')->getData());
        });

        $builder->addEventListener(FormEvents::PRE_SUBMIT, function (FormEvent $event): void {
            $data = $event->getData();

            $optionalFields = ['locked'];
            foreach ($optionalFields as $field) {
                if (!(isset($data[$field]) && $this->isEmpty($data[$field]))) {
                    continue;
                }

                unset($data[$field]);
            }

            $event->setData($data);
        });
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Cms::class,
            'is_admin' => false,
            'edit_locale' => 'en',
        ]);
    }

    private function isEmpty(mixed $value): bool
    {
        return $value === null || $value === '' || is_array($value) && count($value) === 0;
    }
}
