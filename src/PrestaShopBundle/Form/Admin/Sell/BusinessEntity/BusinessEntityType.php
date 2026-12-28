<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Form\Admin\Sell\BusinessEntity;

use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\QueryResult\AddressForViewing;
use PrestaShopBundle\Entity\Enum\AddressTypeEnum;
use PrestaShopBundle\Form\Admin\Type\ShopSelectorType;
use PrestaShopBundle\Form\Admin\Type\TranslatorAwareType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

class BusinessEntityType extends TranslatorAwareType
{
    public const BILLING_ADDRESS_AS_SHIPPING_ADDRESS = 'billing_address_as_shipping_address';
    public const BILLING_ADDRESS_TYPE = 'billing_address';
    public const DEFAULT_BILLING_ADDRESS = 'default_billing_address';
    public const DEFAULT_SHIPPING_ADDRESS = 'default_shipping_address';
    public const GENERAL_INFORMATION = 'general_information';
    public const OPTION_BILLING_ADDRESS_REQUIRED = 'billing_address_required';
    public const OPTION_DELIVERY_ADDRESSES = 'delivery_addresses';
    public const OPTION_INVOICE_ADDRESSES = 'invoice_addresses';
    public const SECTION_BILLING_ADDRESSES = 'billing_addresses';
    public const SECTION_SHIPPING_ADDRESSES = 'shipping_addresses';
    public const SHIPPING_ADDRESS_TYPE = 'shipping_address';
    public const SHOP_ID = 'shop_id';

    public function buildForm(FormBuilderInterface $builder, array $options)
    {
        $builder
            ->add(self::GENERAL_INFORMATION, BusinessEntityGeneralInformationType::class, [
                'label' => $this->trans('General information', 'Admin.Global'),
            ])
            ->add(self::SECTION_BILLING_ADDRESSES, BusinessEntityAddressesType::class, [
                'label' => $this->trans('Billing address', 'Admin.Orderscustomers.Feature'),
                BusinessEntityAddressesType::OPTION_ADDRESS_TYPE => self::BILLING_ADDRESS_TYPE,
            ])
            ->add(self::SECTION_SHIPPING_ADDRESSES, BusinessEntityAddressesType::class, [
                'label' => $this->trans('Shipping address', 'Admin.Orderscustomers.Feature'),
                BusinessEntityAddressesType::OPTION_ADDRESS_TYPE => self::SHIPPING_ADDRESS_TYPE,
            ])
            ->add(self::SHOP_ID, HiddenType::class)
        ;

        $builder->addEventListener(FormEvents::PRE_SET_DATA, function (FormEvent $event): void {
            $data = $event->getData();
            if (!empty($data[self::SHOP_ID])) {
                return;
            }

            $event->getForm()->add(self::SHOP_ID, ShopSelectorType::class);
        });
    }

    public function finishView(FormView $view, FormInterface $form, array $options): void
    {
        $billingAddressIds = $this->attachLinkedAddresses(
            $view[self::SECTION_BILLING_ADDRESSES][self::BILLING_ADDRESS_TYPE],
            $options[self::OPTION_INVOICE_ADDRESSES]
        );

        $view->vars['default_delivery_address_preselected'] = $this->preselectsDefaultDeliveryAddress($form);

        $shippingAddressesView = $view[self::SECTION_SHIPPING_ADDRESSES][self::SHIPPING_ADDRESS_TYPE];
        $this->attachLinkedAddresses($shippingAddressesView, $options[self::OPTION_DELIVERY_ADDRESSES]);

        $isMirroredBillingAddress = static fn (AddressForViewing $address): bool => AddressTypeEnum::BOTH === $address->getAddressType()
            && !$address->isDefault()
            && in_array($address->getAddressId(), $billingAddressIds, true);
        $shippingAddressesView->vars['mirrored_addresses'] = array_values(
            array_filter($options[self::OPTION_DELIVERY_ADDRESSES], $isMirroredBillingAddress)
        );
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);

        $resolver
            ->setDefaults([
                'constraints' => fn (Options $options): array => [
                    new Callback($this->billingAddressValidator($options[self::OPTION_BILLING_ADDRESS_REQUIRED])),
                ],
                self::OPTION_BILLING_ADDRESS_REQUIRED => true,
                self::OPTION_DELIVERY_ADDRESSES => [],
                self::OPTION_INVOICE_ADDRESSES => [],
            ])
            ->setAllowedTypes(self::OPTION_BILLING_ADDRESS_REQUIRED, 'bool')
            ->setAllowedTypes(self::OPTION_DELIVERY_ADDRESSES, AddressForViewing::class . '[]')
            ->setAllowedTypes(self::OPTION_INVOICE_ADDRESSES, AddressForViewing::class . '[]');
    }

    private function preselectsDefaultDeliveryAddress(FormInterface $form): bool
    {
        $shippingSection = $form->get(self::SECTION_SHIPPING_ADDRESSES);

        if ($shippingSection->get(self::BILLING_ADDRESS_AS_SHIPPING_ADDRESS)->getData()) {
            return count($form->get(self::SECTION_BILLING_ADDRESSES)->get(self::BILLING_ADDRESS_TYPE)) > 0;
        }

        return count($shippingSection->get(self::SHIPPING_ADDRESS_TYPE)) > 0;
    }

    private function billingAddressValidator(bool $isBillingAddressRequired): callable
    {
        $usedAsShippingMessage = $this->trans(
            'At least one billing address is required if you want to use default billing address as shipping address.',
            'Admin.Notifications.Error'
        );
        $requiredMessage = $this->trans('At least one billing address is required.', 'Admin.Notifications.Error');

        return static function (?array $data, ExecutionContextInterface $context) use ($isBillingAddressRequired, $usedAsShippingMessage, $requiredMessage): void {
            if (!empty($data[self::BILLING_ADDRESS_TYPE])) {
                return;
            }

            if ($isBillingAddressRequired) {
                $message = $requiredMessage;
            } elseif (!empty($data[self::BILLING_ADDRESS_AS_SHIPPING_ADDRESS])) {
                $message = $usedAsShippingMessage;
            } else {
                return;
            }

            $context->buildViolation($message)
                ->atPath(sprintf('[%s]', self::BILLING_ADDRESS_TYPE))
                ->addViolation();
        };
    }

    /**
     * @param AddressForViewing[] $linkedAddresses
     *
     * @return list<int> the ids of the linked addresses the collection lists
     */
    private function attachLinkedAddresses(FormView $addressesView, array $linkedAddresses): array
    {
        $linkedAddressesById = [];
        foreach ($linkedAddresses as $linkedAddress) {
            $linkedAddressesById[$linkedAddress->getAddressId()] = $linkedAddress;
        }

        $listedAddressIds = [];
        foreach ($addressesView as $addressView) {
            if (!isset($addressView[BusinessEntityAddressType::FIELD_ADDRESS_ID])) {
                continue;
            }

            $addressId = (int) $addressView[BusinessEntityAddressType::FIELD_ADDRESS_ID]->vars['value'];
            $listedAddressIds[] = $addressId;
            $addressView->vars['linked_address'] = $linkedAddressesById[$addressId] ?? null;
        }

        return $listedAddressIds;
    }
}
