<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Form\Admin\Sell\BusinessEntity;

use PrestaShopBundle\Form\Admin\Type\IconButtonType;
use PrestaShopBundle\Form\Admin\Type\SwitchType;
use PrestaShopBundle\Form\Admin\Type\TranslatorAwareType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

class BusinessEntityAddressesType extends TranslatorAwareType
{
    public const FIELD_ADD_ADDRESS = 'add_address';
    public const OPTION_ADDRESS_TYPE = 'address_type';

    /**
     * @param array<int, array<string, mixed>> $locales
     */
    public function __construct(
        TranslatorInterface $translator,
        array $locales,
        private readonly int $contextCountryId,
    ) {
        parent::__construct($translator, $locales);
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $isShipping = BusinessEntityType::SHIPPING_ADDRESS_TYPE === $options[self::OPTION_ADDRESS_TYPE];
        $collectionClass = $isShipping ? 'shipping_addresses js-business-entity-shipping-form' : 'billing_addresses';

        if ($isShipping) {
            $builder->add(BusinessEntityType::BILLING_ADDRESS_AS_SHIPPING_ADDRESS, SwitchType::class, [
                'label' => $this->trans('Use default billing address as shipping address', 'Admin.Global'),
                'required' => false,
            ]);
        }

        $builder
            ->add($options[self::OPTION_ADDRESS_TYPE], CollectionType::class, [
                'entry_type' => BusinessEntityAddressType::class,
                'allow_add' => true,
                'allow_delete' => true,
                'label' => false,
                'prototype_data' => [BusinessEntityAddressType::FIELD_COUNTRY_ID => $this->contextCountryId],
                'block_prefix' => 'business_entity_address_collection',
                'attr' => [
                    'class' => $collectionClass . ' list-unstyled',
                    'data-address-label-template' => $this->trans('Address #%position%', 'Admin.Global'),
                    'data-default-address-removal-error' => $this->trans('Set another address as default before deleting this one.', 'Admin.Notifications.Error'),
                ],
            ])
            ->add(
                $isShipping ? BusinessEntityType::DEFAULT_SHIPPING_ADDRESS : BusinessEntityType::DEFAULT_BILLING_ADDRESS,
                HiddenType::class
            )
            ->add(self::FIELD_ADD_ADDRESS, IconButtonType::class, [
                'label' => $this->trans('Add address', 'Admin.Global'),
                'icon' => 'add',
                'attr' => [
                    'class' => 'btn-outline-secondary' . ($isShipping ? ' js-business-entity-shipping-form' : ''),
                ],
            ]);
    }

    public function finishView(FormView $view, FormInterface $form, array $options): void
    {
        $addressesView = $view[$options[self::OPTION_ADDRESS_TYPE]];
        $addressKeys = array_keys($addressesView->children);
        $addressesView->vars['next_index'] = $addressKeys ? max(array_map('intval', $addressKeys)) + 1 : 1;

        $switch = BusinessEntityType::BILLING_ADDRESS_AS_SHIPPING_ADDRESS;
        if (isset($view[$switch]) && $view[$switch]->vars['data']) {
            foreach ([$addressesView, $view[self::FIELD_ADD_ADDRESS]] as $shippingFormView) {
                $shippingFormView->vars['attr']['class'] .= ' d-none';
            }
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);

        $resolver
            ->setRequired(self::OPTION_ADDRESS_TYPE)
            ->setAllowedValues(self::OPTION_ADDRESS_TYPE, [BusinessEntityType::BILLING_ADDRESS_TYPE, BusinessEntityType::SHIPPING_ADDRESS_TYPE])
            ->setDefaults([
                'inherit_data' => true,
                'form_theme' => '@PrestaShop/Admin/Sell/BusinessEntity/FormTheme/addresses.html.twig',
            ]);
    }
}
