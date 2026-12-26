<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\OrderReturn;

use PrestaShop\PrestaShop\Adapter\Configuration;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\OrderReturn\Configuration\OrderReturnOptionsConfiguration;
use Symfony\Component\Intl\Countries;

final class MerchantReturnPolicyDataProvider
{
    public function __construct(private readonly Configuration $configuration)
    {
    }

    public function getPolicy(ShopConstraint $shopConstraint, int $languageId): ?array
    {
        $urls = $this->configuration->get(OrderReturnOptionsConfiguration::MERCHANT_RETURN_POLICY_URL, [], $shopConstraint);
        if (!is_array($urls)) {
            return null;
        }
        $defaultLanguageId = (int) $this->configuration->get('PS_LANG_DEFAULT', null, $shopConstraint);
        $url = trim((string) ($urls[$languageId] ?? ''));
        if ($url === '') {
            $url = trim((string) ($urls[$defaultLanguageId] ?? ''));
        }
        if ($url !== '') {
            $parts = parse_url($url);
            if (strlen($url) > 2048 || !filter_var($url, FILTER_VALIDATE_URL)
                || !is_array($parts) || !in_array($parts['scheme'] ?? '', ['http', 'https'], true)
                || isset($parts['user']) || isset($parts['pass'])) {
                return null;
            }

            return ['@type' => 'MerchantReturnPolicy', 'merchantReturnLink' => $url];
        }

        // Native RMA settings alone neither describe the merchant's terms nor their markets.
        if (!$this->configuration->get('PS_ORDER_RETURN', false, $shopConstraint)) {
            return null;
        }
        $countries = json_decode((string) $this->configuration->get(OrderReturnOptionsConfiguration::MERCHANT_RETURN_COUNTRIES, '', $shopConstraint), true);
        if (!is_array($countries) || !array_is_list($countries) || !$countries || count($countries) > 50) {
            return null;
        }
        foreach ($countries as $country) {
            if (!is_string($country) || !Countries::exists($country)) {
                return null;
            }
        }
        $days = filter_var($this->configuration->get('PS_ORDER_RETURN_NB_DAYS', null, $shopConstraint), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($days === false) {
            return null;
        }
        $policy = [
            '@type' => 'MerchantReturnPolicy',
            'applicableCountry' => array_values(array_unique($countries)),
            'returnPolicyCategory' => $days > 0
                ? 'https://schema.org/MerchantReturnFiniteReturnWindow'
                : 'https://schema.org/MerchantReturnUnlimitedWindow',
        ];
        if ($days > 0) {
            $policy['merchantReturnDays'] = $days;
        }

        return $policy;
    }
}
