<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShopBundle\Form\Admin\Configure\ShopParameters\ProductPreferences;

use PrestaShop\PrestaShop\Core\Domain\Product\Pack\ValueObject\PackStockType;
use PrestaShopBundle\Form\Admin\Type\MultistoreConfigurationType;
use PrestaShopBundle\Form\Admin\Type\SwitchType;
use PrestaShopBundle\Form\Admin\Type\TranslatableType;
use PrestaShopBundle\Form\Admin\Type\TranslatorAwareType;
use PrestaShopBundle\Form\Extension\MultistoreConfigurationTypeExtension;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Class generates "Products stock" form
 * in "Configure > Shop Parameters > Product Settings" page.
 */
class StockType extends TranslatorAwareType
{
    /**
     * {@inheritdoc}
     */
    public function buildForm(FormBuilderInterface $builder, array $options)
    {
        $builder
            ->add('stock_management', SwitchType::class, [
                'label' => $this->trans(
                    'Enable stock management',
                    'Admin.Shopparameters.Feature'
                ),
                'required' => false,
                'multistore_configuration_key' => 'PS_STOCK_MANAGEMENT',
            ])
            ->add('pack_stock_management', ChoiceType::class, [
                'label' => $this->trans(
                    'Default pack stock behavior',
                    'Admin.Shopparameters.Feature'
                ),
                'help' => $this->trans(
                    'For packs of products, stocks can be managed manually or automatically based on individual product stock levels. Further customization is possible for each product.',
                    'Admin.Shopparameters.Help'
                ),
                'choices' => [
                    'Use pack quantity' => PackStockType::STOCK_TYPE_PACK_ONLY,
                    'Use quantity of products in the pack' => PackStockType::STOCK_TYPE_PRODUCTS_ONLY,
                    'Use both, whatever is lower' => PackStockType::STOCK_TYPE_BOTH,
                ],
                'choice_translation_domain' => 'Admin.Catalog.Feature',
                'required' => false,
                'placeholder' => false,
                'multistore_configuration_key' => 'PS_PACK_STOCK_TYPE',
            ])
            ->add('display_unavailable_attributes', SwitchType::class, [
                'label' => $this->trans(
                    'Display unavailable attributes on the product page',
                    'Admin.Shopparameters.Feature'
                ),
                'help' => $this->trans(
                    'If an attribute is not available in every product combination, it will not be displayed.',
                    'Admin.Shopparameters.Help'
                ),
                'required' => false,
                'multistore_configuration_key' => 'PS_DISP_UNAVAILABLE_ATTR',
            ])
            ->add('combination_preselection', ChoiceType::class, [
                'label' => $this->trans(
                    'Combination selected when opening a product',
                    'Admin.Shopparameters.Feature'
                ),
                'help' => $this->trans(
                    'Only used when unavailable attributes are displayed and the customer has not chosen a combination yet. If all combinations are out of stock, the default one is selected.',
                    'Admin.Shopparameters.Help'
                ),
                'choices' => [
                    'Default combination' => 'default',
                    'First available combination if the default one is out of stock' => 'first_available',
                ],
                'choice_translation_domain' => 'Admin.Shopparameters.Feature',
                'required' => false,
                'placeholder' => false,
                'multistore_configuration_key' => 'PS_COMBINATION_PRESELECTION',
            ])
            ->add('display_last_quantities', IntegerType::class, [
                'label' => $this->trans(
                    'Display remaining quantities when the quantity is lower than',
                    'Admin.Shopparameters.Feature'
                ),
                'help' => $this->trans(
                    'Set to "0" to disable this feature.',
                    'Admin.Shopparameters.Help'
                ),
                'required' => false,
                'multistore_configuration_key' => 'PS_LAST_QTIES',
            ])
            ->add('allow_ordering_oos', SwitchType::class, [
                'label' => $this->trans(
                    'Allow ordering of out-of-stock products',
                    'Admin.Shopparameters.Feature'
                ),
                'help' => $this->trans(
                    'Allow or deny customers to order products that are out of stock. Further customization is possible for each product.',
                    'Admin.Shopparameters.Help',
                    [
                        '%add_to_cart_label%' => $this->trans(
                            'Add to cart',
                            'Shop.Theme.Actions'
                        ),
                    ]
                ),
                'required' => false,
                'multistore_configuration_key' => 'PS_ORDER_OUT_OF_STOCK',
            ])
            ->add('in_stock_label', TranslatableType::class, [
                'label' => $this->trans(
                    'Label of in-stock products',
                    'Admin.Shopparameters.Feature'
                ),
                'type' => TextType::class,
                'only_enabled_locales' => false,
                'options' => [
                    'attr' => [
                        'placeholder' => $this->trans('In stock', 'Admin.Shopparameters.Help'),
                    ],
                ],
                'required' => false,
                'help' => $this->trans('This will be the default displayed availability of a product, if there is at least 1 in stock. If you don\'t enter anything, nothing will be displayed. Further customization is possible for each product.', 'Admin.Catalog.Help'),
                'multistore_configuration_key' => 'PS_LABEL_IN_STOCK_PRODUCTS',
            ])
            ->add('oos_allowed_backorders', TranslatableType::class, [
                'label' => $this->trans(
                    'Label of out-of-stock products with allowed backorders',
                    'Admin.Shopparameters.Feature'
                ),
                'type' => TextType::class,
                'only_enabled_locales' => false,
                'options' => [
                    'attr' => [
                        'placeholder' => $this->trans('On backorder', 'Admin.Shopparameters.Help'),
                    ],
                ],
                'required' => false,
                'help' => $this->trans('This will be the default displayed availability of a product, if it\'s not in stock and backordering it is enabled. If you don\'t enter anything, nothing will be displayed. Further customization is possible for each product.', 'Admin.Catalog.Help'),
                'multistore_configuration_key' => 'PS_LABEL_OOS_PRODUCTS_BOA',
            ])
            ->add('oos_denied_backorders', TranslatableType::class, [
                'label' => $this->trans(
                    'Label of out-of-stock products with denied backorders',
                    'Admin.Shopparameters.Feature'
                ),
                'type' => TextType::class,
                'only_enabled_locales' => false,
                'options' => [
                    'attr' => [
                        'placeholder' => $this->trans('Out of stock', 'Admin.Shopparameters.Help'),
                    ],
                ],
                'required' => false,
                'help' => $this->trans('This will be the default displayed availability of a product, if it\'s not in stock and backordering it is denied. If you don\'t enter anything, nothing will be displayed. Further customization is possible for each product.', 'Admin.Catalog.Help'),
                'multistore_configuration_key' => 'PS_LABEL_OOS_PRODUCTS_BOD',
            ])
            ->add('delivery_time', TranslatableType::class, [
                'label' => $this->trans(
                    'Delivery time of in-stock products',
                    'Admin.Shopparameters.Feature'
                ),
                'help' => $this->trans(
                    'Advised for European merchants to be legally compliant (eg: Delivered within 3-4 days)',
                    'Admin.Shopparameters.Help'
                ) . '<br />' . $this->trans(
                    'Leave empty to disable',
                    'Admin.Shopparameters.Feature'
                ),
                'type' => TextType::class,
                'only_enabled_locales' => false,
                'options' => [
                    'attr' => [
                        'placeholder' => $this->trans('Delivered within 3-4 days', 'Admin.Shopparameters.Help'),
                    ],
                ],
                'required' => false,
                'multistore_configuration_key' => 'PS_LABEL_DELIVERY_TIME_AVAILABLE',
            ])
            ->add('oos_delivery_time', TranslatableType::class, [
                'label' => $this->trans(
                    'Delivery time of out-of-stock products with allowed backorders',
                    'Admin.Shopparameters.Feature'
                ),
                'help' => $this->trans(
                    'Advised for European merchants to be legally compliant (eg: Delivered within 5-7 days)',
                    'Admin.Shopparameters.Help'
                ) . '<br />' . $this->trans(
                    'Leave empty to disable',
                    'Admin.Shopparameters.Feature'
                ),
                'type' => TextType::class,
                'only_enabled_locales' => false,
                'options' => [
                    'attr' => [
                        'placeholder' => $this->trans('Delivered within 5-7 days', 'Admin.Shopparameters.Help'),
                    ],
                ],
                'required' => false,
                'multistore_configuration_key' => 'PS_LABEL_DELIVERY_TIME_OOSBOA',
            ])
            ->add('oos_show_label_listing_pages', SwitchType::class, [
                'label' => $this->trans(
                    'Display out-of-stock label on product listing pages',
                    'Admin.Shopparameters.Feature'
                ),
                'help' => $this->trans(
                    'Note that the label will be displayed only if backorders are denied.',
                    'Admin.Shopparameters.Help'
                ),
                'required' => false,
                'multistore_configuration_key' => 'PS_SHOW_LABEL_OOS_LISTING_PAGES',
            ]);
    }

    /**
     * {@inheritdoc}
     */
    public function configureOptions(OptionsResolver $resolver)
    {
        $resolver->setDefaults([
            'translation_domain' => 'Admin.Shopparameters.Feature',
        ]);
    }

    /**
     * {@inheritdoc}
     */
    public function getBlockPrefix()
    {
        return 'product_preferences_stock_block';
    }

    /**
     * {@inheritdoc}
     *
     * @see MultistoreConfigurationTypeExtension
     */
    public function getParent(): string
    {
        return MultistoreConfigurationType::class;
    }
}
