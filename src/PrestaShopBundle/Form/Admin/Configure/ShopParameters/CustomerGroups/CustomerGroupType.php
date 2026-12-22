<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Form\Admin\Configure\ShopParameters\CustomerGroups;

use PrestaShop\PrestaShop\Core\ConstraintValidator\Constraints\DefaultLanguage;
use PrestaShop\PrestaShop\Core\ConstraintValidator\Constraints\TypedRegex;
use PrestaShop\PrestaShop\Core\Context\ShopContext;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\CustomerGroupSettings;
use PrestaShop\PrestaShop\Core\Feature\FeatureInterface;
use PrestaShop\PrestaShop\Core\Form\FormChoiceAttributeProviderInterface;
use PrestaShop\PrestaShop\Core\Form\FormChoiceProviderInterface;
use PrestaShopBundle\Form\Admin\Type\ShopChoiceTreeType;
use PrestaShopBundle\Form\Admin\Type\SwitchType;
use PrestaShopBundle\Form\Admin\Type\TranslatableType;
use PrestaShopBundle\Form\Admin\Type\TranslatorAwareType;
use Symfony\Component\Form\DataTransformerInterface;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Range;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Customer group add/edit form; the category reductions and authorized modules only exist once the group is created.
 */
final class CustomerGroupType extends TranslatorAwareType
{
    public const PRICE_DISPLAY_TAX_INCLUDED = 0;

    public const PRICE_DISPLAY_TAX_EXCLUDED = 1;

    public function __construct(
        TranslatorInterface $translator,
        array $locales,
        private readonly FeatureInterface $multistoreFeature,
        private readonly FormChoiceProviderInterface&FormChoiceAttributeProviderInterface $moduleByIdChoiceProvider,
        private readonly DataTransformerInterface $defaultLanguageToFilledArrayDataTransformer,
        private readonly ShopContext $shopContext,
    ) {
        parent::__construct($translator, $locales);
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TranslatableType::class, [
                'label' => $this->trans('Name', 'Admin.Global'),
                'type' => TextType::class,
                'constraints' => [
                    new DefaultLanguage(),
                ],
                'options' => [
                    'constraints' => [
                        new TypedRegex([
                            'type' => TypedRegex::TYPE_GENERIC_NAME,
                        ]),
                        new Length([
                            'max' => CustomerGroupSettings::MAX_NAME_LENGTH,
                            'maxMessage' => $this->trans(
                                'This field cannot be longer than %limit% characters',
                                'Admin.Notifications.Error',
                                ['%limit%' => CustomerGroupSettings::MAX_NAME_LENGTH]
                            ),
                        ]),
                    ],
                ],
                'help' => $this->trans('Invalid characters: %chars%', 'Admin.Notifications.Info', ['%chars%' => '<>{}']),
            ])
            ->add('reduction', NumberType::class, [
                'label' => $this->trans('Discount', 'Admin.Global'),
                'help' => $this->trans('Automatically apply this value as a discount on all products for members of this customer group.', 'Admin.Shopparameters.Help'),
                'unit' => '%',
                'scale' => 2,
                'constraints' => [
                    new NotBlank(),
                    new Range([
                        'min' => 0,
                        'max' => 100,
                        'notInRangeMessage' => $this->trans(
                            'The discount value is incorrect (must be a percentage).',
                            'Admin.Shopparameters.Notification'
                        ),
                    ]),
                ],
            ])
            ->add('price_display_method', ChoiceType::class, [
                'label' => $this->trans('Price display method', 'Admin.Shopparameters.Feature'),
                'help' => $this->trans('How prices are displayed in the order summary for this customer group.', 'Admin.Shopparameters.Help'),
                'choices' => [
                    $this->trans('Tax excluded', 'Admin.Global') => self::PRICE_DISPLAY_TAX_EXCLUDED,
                    $this->trans('Tax included', 'Admin.Global') => self::PRICE_DISPLAY_TAX_INCLUDED,
                ],
                'placeholder' => false,
            ])
            ->add('show_prices', SwitchType::class, [
                'label' => $this->trans('Show prices', 'Admin.Shopparameters.Feature'),
                'help' => $this->trans('Customers in this group can view prices.', 'Admin.Shopparameters.Help')
                    . ' ' . $this->trans('Need to hide prices for all groups? Save time, enable catalog mode in Product Settings instead.', 'Admin.Shopparameters.Help'),
            ])
        ;
        // The languages left empty get the default language name, like the legacy page
        $builder->get('name')->addModelTransformer($this->defaultLanguageToFilledArrayDataTransformer);

        if ($options['is_edition']) {
            $this->addEditionFields($builder);
        }

        if ($this->multistoreFeature->isUsed()) {
            $builder->add('shop_association', ShopChoiceTreeType::class, [
                'label' => $this->trans('Store association', 'Admin.Global'),
                // The default value is the context shops, which would replace an empty selection before it is validated
                'default_empty_data' => null,
                'constraints' => [
                    new NotBlank([
                        'message' => $this->trans(
                            'The %s field is required.',
                            'Admin.Notifications.Error',
                            [sprintf('"%s"', $this->trans('Store association', 'Admin.Global'))]
                        ),
                    ]),
                ],
            ]);
        }
    }

    private function addEditionFields(FormBuilderInterface $builder): void
    {
        $authorizedModulesOptions = [
            'label' => $this->trans('Authorized modules', 'Admin.Shopparameters.Feature'),
            'label_tag_name' => 'h3',
            'choices' => $this->moduleByIdChoiceProvider->getChoices(),
            'choice_attr' => $this->moduleByIdChoiceProvider->getChoicesAttributes(),
            'expanded' => true,
            'multiple' => true,
            'required' => false,
            'block_prefix' => 'customer_group_authorized_modules',
        ];

        $builder
            ->add('category_reductions', CollectionType::class, [
                'label' => $this->trans('Category discount', 'Admin.Shopparameters.Feature'),
                'entry_type' => CategoryReductionType::class,
                'allow_add' => true,
                'allow_delete' => true,
                'prototype' => true,
                'required' => false,
                'block_prefix' => 'customer_group_category_reductions',
            ])
            ->add('category_reduction_picker', CategoryReductionPickerType::class, [
                'label' => false,
                'mapped' => false,
                'required' => false,
            ])
            ->add('authorized_modules', ChoiceType::class, $authorizedModulesOptions)
        ;

        $builder->addEventListener(FormEvents::PRE_SET_DATA, function (FormEvent $event) use ($authorizedModulesOptions): void {
            if (isset($event->getData()['authorized_modules'])) {
                return;
            }

            // The modules are only readable for a shop of the group: disabled switches would read as "no module authorized"
            $event->getForm()->add('authorized_modules', ChoiceType::class, array_merge($authorizedModulesOptions, [
                'choices' => [],
                'disabled' => true,
                'alert_message' => $this->shopContext->getShopConstraint()->isSingleShopContext()
                    ? $this->trans('This group is not associated with the current store, so its modules cannot be changed here. Every module is authorized on the stores you add to it.', 'Admin.Shopparameters.Help')
                    : $this->trans('The authorized modules can only be edited in a single store context. Select a store to edit them.', 'Admin.Shopparameters.Help'),
                'alert_position' => 'prepend',
            ]));
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);
        $resolver
            ->setDefaults([
                'is_edition' => false,
                'form_theme' => [
                    '@PrestaShop/Admin/TwigTemplateForm/prestashop_ui_kit.html.twig',
                    '@PrestaShop/Admin/Configure/ShopParameters/CustomerSettings/Groups/FormTheme/customer_group.html.twig',
                ],
            ])
            ->setAllowedTypes('is_edition', 'bool')
        ;
    }
}
