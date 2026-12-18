<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShopBundle\Form\Admin\Sell\CustomerService\OrderReturn;

use PrestaShop\PrestaShop\Core\OrderReturn\Configuration\OrderReturnOptionsConfiguration;
use PrestaShopBundle\Form\Admin\Type\MultistoreConfigurationType;
use PrestaShopBundle\Form\Admin\Type\SwitchType;
use PrestaShopBundle\Form\Admin\Type\TranslatableType;
use PrestaShopBundle\Form\Admin\Type\TranslatorAwareType;
use PrestaShopBundle\Form\Extension\MultistoreConfigurationTypeExtension;
use Symfony\Component\Form\Extension\Core\Type\CountryType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Count;
use Symfony\Component\Validator\Constraints\GreaterThanOrEqual;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\Url;

/**
 * Form type for order return (merchandise return) options
 */
class OrderReturnOptionsType extends TranslatorAwareType
{
    public const FIELD_ENABLE_ORDER_RETURN = 'enable_order_return';
    public const FIELD_ORDER_RETURN_PERIOD_IN_DAYS = 'order_return_period_in_days';
    public const FIELD_ORDER_RETURN_PREFIX = 'order_return_prefix';
    public const FIELD_MERCHANT_RETURN_COUNTRIES = 'merchant_return_countries';
    public const FIELD_MERCHANT_RETURN_POLICY_URL = 'merchant_return_policy_url';

    /**
     * {@inheritdoc}
     */
    public function buildForm(FormBuilderInterface $builder, array $options)
    {
        $builder
            ->add(static::FIELD_ENABLE_ORDER_RETURN, SwitchType::class, [
                'label' => $this->trans(
                    'Enable returns',
                    'Admin.Orderscustomers.Feature'
                ),
                'required' => false,
                'multistore_configuration_key' => 'PS_ORDER_RETURN',
            ])
            ->add(static::FIELD_ORDER_RETURN_PERIOD_IN_DAYS, IntegerType::class, [
                'label' => $this->trans(
                    'Return window',
                    'Admin.Orderscustomers.Feature'
                ),
                'help' => $this->trans(
                    'Maximum number of days to return a product after the delivery date.',
                    'Admin.Orderscustomers.Help'
                ),
                'required' => false,
                'constraints' => new GreaterThanOrEqual([
                    'value' => 0,
                ]),
                'multistore_configuration_key' => 'PS_ORDER_RETURN_NB_DAYS',
            ])
            ->add(static::FIELD_ORDER_RETURN_PREFIX, TranslatableType::class, [
                'label' => $this->trans(
                    'Return prefix',
                    'Admin.Orderscustomers.Feature'
                ),
                'help' => $this->trans(
                    'Prefix used for merchandise returns (e.g. RE00001).',
                    'Admin.Orderscustomers.Help'
                ),
                'required' => false,
                'multistore_configuration_key' => 'PS_RETURN_PREFIX',
            ])
            ->add(self::FIELD_MERCHANT_RETURN_POLICY_URL, TranslatableType::class, [
                'label' => $this->trans('Published return policy URL', 'Admin.Orderscustomers.Feature'),
                'help' => $this->trans('Optional link to your return policy, published in structured data even when online return requests are disabled. This link takes precedence over the return window and countries below.', 'Admin.Orderscustomers.Help'),
                'required' => false,
                'type' => UrlType::class,
                'options' => ['constraints' => [new Url(['protocols' => ['http', 'https']]), new Length(['max' => 2048])]],
                'multistore_configuration_key' => OrderReturnOptionsConfiguration::MERCHANT_RETURN_POLICY_URL,
            ])
            ->add(self::FIELD_MERCHANT_RETURN_COUNTRIES, CountryType::class, [
                'label' => $this->trans('Return policy countries', 'Admin.Orderscustomers.Feature'),
                'help' => $this->trans('Optional countries where your return policy applies, not your shop address. Select these only if the return window above accurately describes your policy from the delivery date. With no policy URL and no countries, no policy is published.', 'Admin.Orderscustomers.Help'),
                'required' => false,
                'multiple' => true,
                'constraints' => [new Count(['max' => 50])],
                'multistore_configuration_key' => OrderReturnOptionsConfiguration::MERCHANT_RETURN_COUNTRIES,
            ])
        ;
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
