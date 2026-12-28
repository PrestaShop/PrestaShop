<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Core\OrderReturn\Configuration;

use PrestaShop\PrestaShop\Core\Configuration\AbstractMultistoreConfiguration;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Provides data configuration for the merchandise returns options form (canonical domain name: OrderReturn).
 */
class OrderReturnOptionsConfiguration extends AbstractMultistoreConfiguration
{
    public const MERCHANT_RETURN_COUNTRIES = 'PS_MERCHANT_RETURN_COUNTRIES';
    public const MERCHANT_RETURN_POLICY_URL = 'PS_MERCHANT_RETURN_POLICY_URL';

    private const CONFIGURATION_FIELDS = [
        'enable_order_return',
        'order_return_period_in_days',
        'order_return_prefix',
        'merchant_return_policy_url',
        'merchant_return_countries',
    ];

    /**
     * {@inheritdoc}
     */
    public function getConfiguration()
    {
        $shopConstraint = $this->getShopConstraint();
        $countries = json_decode((string) $this->configuration->get(self::MERCHANT_RETURN_COUNTRIES, '', $shopConstraint), true);

        return [
            'enable_order_return' => (bool) $this->configuration->get('PS_ORDER_RETURN', null, $shopConstraint),
            'order_return_period_in_days' => (int) $this->configuration->get('PS_ORDER_RETURN_NB_DAYS', null, $shopConstraint),
            'order_return_prefix' => $this->configuration->get('PS_RETURN_PREFIX', null, $shopConstraint),
            'merchant_return_policy_url' => (array) $this->configuration->get(self::MERCHANT_RETURN_POLICY_URL, [], $shopConstraint),
            'merchant_return_countries' => is_array($countries) && array_is_list($countries) ? $countries : [],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function updateConfiguration(array $configuration)
    {
        if (!$this->validateConfiguration($configuration)) {
            return [
                [
                    'key' => 'Invalid configuration',
                    'parameters' => [],
                    'domain' => 'Admin.Notifications.Warning',
                ],
            ];
        }
        $shopConstraint = $this->getShopConstraint();
        $this->updateConfigurationValue(
            'PS_ORDER_RETURN',
            'enable_order_return',
            $configuration,
            $shopConstraint
        );
        $this->updateConfigurationValue(
            'PS_ORDER_RETURN_NB_DAYS',
            'order_return_period_in_days',
            $configuration,
            $shopConstraint
        );
        $this->updateConfigurationValue(
            'PS_RETURN_PREFIX',
            'order_return_prefix',
            $configuration,
            $shopConstraint
        );

        $this->updateConfigurationValue(
            self::MERCHANT_RETURN_POLICY_URL,
            'merchant_return_policy_url',
            $configuration,
            $shopConstraint
        );
        // Configuration arrays are translated values; countries must be stored as one JSON value.
        if (array_key_exists('merchant_return_countries', $configuration)) {
            $configuration['merchant_return_countries'] = json_encode($configuration['merchant_return_countries']);
        }
        $this->updateConfigurationValue(
            self::MERCHANT_RETURN_COUNTRIES,
            'merchant_return_countries',
            $configuration,
            $shopConstraint
        );

        return [];
    }

    /**
     * @return OptionsResolver
     */
    protected function buildResolver(): OptionsResolver
    {
        return (new OptionsResolver())
            ->setDefined(self::CONFIGURATION_FIELDS)
            ->setAllowedTypes('enable_order_return', 'bool')
            ->setAllowedTypes('order_return_period_in_days', 'int')
            ->setAllowedTypes('order_return_prefix', 'array')
            ->setAllowedTypes('merchant_return_policy_url', 'array')
            ->setAllowedTypes('merchant_return_countries', 'array');
    }
}
