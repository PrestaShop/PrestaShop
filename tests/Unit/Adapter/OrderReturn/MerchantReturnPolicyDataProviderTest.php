<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Adapter\OrderReturn;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Configuration;
use PrestaShop\PrestaShop\Adapter\OrderReturn\MerchantReturnPolicyDataProvider;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\OrderReturn\Configuration\OrderReturnOptionsConfiguration;

final class MerchantReturnPolicyDataProviderTest extends TestCase
{
    public function testShopSettingsAreNotReusedAcrossRequests(): void
    {
        $configuration = $this->createMock(Configuration::class);
        $configuration->method('get')->willReturnCallback(static function ($key, $default, $constraint) {
            if ($key === OrderReturnOptionsConfiguration::MERCHANT_RETURN_POLICY_URL) {
                return [1 => 'https://example.invalid/shop-' . $constraint->getShopId()->getValue() . '/returns'];
            }

            return $default;
        });
        $provider = new MerchantReturnPolicyDataProvider($configuration);
        foreach ([42, 43, 42] as $shopId) {
            self::assertSame('https://example.invalid/shop-' . $shopId . '/returns', $provider->getPolicy(ShopConstraint::shop($shopId), 1)['merchantReturnLink']);
        }
    }

    /** @dataProvider providePolicies */
    public function testPolicy(array $values, int $languageId, ?array $expected): void
    {
        $scope = ShopConstraint::shop(42);
        $configuration = $this->createMock(Configuration::class);
        $configuration->method('get')->willReturnCallback(function ($key, $default, $constraint) use ($scope, $values) {
            self::assertSame($scope, $constraint);

            return $values[$key] ?? $default;
        });
        $provider = new MerchantReturnPolicyDataProvider($configuration);
        self::assertSame($expected, $provider->getPolicy($scope, $languageId));
    }

    public static function providePolicies(): iterable
    {
        $base = ['PS_ORDER_RETURN' => true, 'PS_ORDER_RETURN_NB_DAYS' => '14', OrderReturnOptionsConfiguration::MERCHANT_RETURN_COUNTRIES => '["CA","US"]'];
        $finite = ['@type' => 'MerchantReturnPolicy', 'applicableCountry' => ['CA', 'US'], 'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow', 'merchantReturnDays' => 14];
        yield 'no opt in' => [[], 1, null];
        yield 'RMA disabled is not prohibited returns' => [['PS_ORDER_RETURN' => false] + $base, 1, null];
        yield 'no assumed address country' => [[OrderReturnOptionsConfiguration::MERCHANT_RETURN_COUNTRIES => '[]'] + $base, 1, null];
        yield 'explicit markets' => [$base, 1, $finite];
        yield 'zero means unlimited' => [['PS_ORDER_RETURN_NB_DAYS' => '0'] + $base, 1, ['@type' => 'MerchantReturnPolicy', 'applicableCountry' => ['CA', 'US'], 'returnPolicyCategory' => 'https://schema.org/MerchantReturnUnlimitedWindow']];
        yield 'duplicate markets' => [[OrderReturnOptionsConfiguration::MERCHANT_RETURN_COUNTRIES => '["CA","US","CA"]'] + $base, 1, $finite];
        foreach (['-1', 'bad', '1.5', ''] as $days) {
            yield 'invalid days ' . $days => [['PS_ORDER_RETURN_NB_DAYS' => $days] + $base, 1, null];
        }
        foreach (['null', '{}', '"CA"', '["ZZ"]', '["ca"]', '[null]', '{"country":"CA"}', json_encode(array_fill(0, 51, 'CA'))] as $countries) {
            yield 'invalid countries ' . $countries => [[OrderReturnOptionsConfiguration::MERCHANT_RETURN_COUNTRIES => $countries] + $base, 1, null];
        }
        $urls = ['PS_LANG_DEFAULT' => 1, OrderReturnOptionsConfiguration::MERCHANT_RETURN_POLICY_URL => [1 => 'https://example.invalid/fr/retours', 2 => 'https://example.invalid/en/returns']];
        yield 'FR URL without RMA' => [$urls, 1, ['@type' => 'MerchantReturnPolicy', 'merchantReturnLink' => 'https://example.invalid/fr/retours']];
        yield 'EN URL' => [$urls, 2, ['@type' => 'MerchantReturnPolicy', 'merchantReturnLink' => 'https://example.invalid/en/returns']];
        yield 'default language fallback' => [$urls, 3, ['@type' => 'MerchantReturnPolicy', 'merchantReturnLink' => 'https://example.invalid/fr/retours']];
        yield 'URL takes precedence' => [$urls + $base, 1, ['@type' => 'MerchantReturnPolicy', 'merchantReturnLink' => 'https://example.invalid/fr/retours']];
        foreach (['javascript:alert(1)', '/relative', 'https://user:pass@example.invalid/', 'ftp://example.invalid/', 'https://example.invalid/' . str_repeat('a', 2048)] as $url) {
            yield 'invalid link ' . substr($url, 0, 50) => [[OrderReturnOptionsConfiguration::MERCHANT_RETURN_POLICY_URL => [1 => $url]] + $base, 1, null];
        }
    }
}
