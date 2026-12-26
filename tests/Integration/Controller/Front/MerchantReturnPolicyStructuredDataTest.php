<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Controller\Front;

use Configuration;
use Context;
use Currency;
use Db;
use Language;
use Link;
use PrestaShop\PrestaShop\Adapter\Presenter\Product\ProductLazyArray;
use PrestaShop\PrestaShop\Core\OrderReturn\Configuration\OrderReturnOptionsConfiguration;
use Product;
use ProductController;
use ReflectionProperty;
use Shop;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class MerchantReturnPolicyStructuredDataTest extends KernelTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();
        Db::getInstance()->execute('START TRANSACTION');
        Configuration::clearConfigurationCacheForTesting();
        Language::resetCache();
    }

    protected function tearDown(): void
    {
        Db::getInstance()->execute('ROLLBACK');
        Configuration::clearConfigurationCacheForTesting();
        Language::resetCache();
        parent::tearDown();
    }

    /** @dataProvider providePolicies */
    public function testFinalProductStructuredData(bool $enabled, int $days, array $countries, array $urls, ?array $expected, bool $french = false): void
    {
        $languageId = 1;
        if ($french) {
            // ObjectModel::add() drops the loaded id, so this inserts a copy of language 1
            $language = new Language(1);
            $language->name = 'French fixture';
            $language->iso_code = 'fr';
            $language->language_code = 'fr';
            $language->locale = 'fr-FR';
            self::assertTrue($language->add(true, false, true));
            $languageId = (int) $language->id;
            $urls[$languageId] = 'https://example.invalid/fr/retours';
            Language::resetCache();
        }
        Configuration::updateValue('PS_ORDER_RETURN', (int) $enabled, false, null, 1);
        Configuration::updateValue('PS_ORDER_RETURN_NB_DAYS', $days, false, null, 1);
        Configuration::updateValue(OrderReturnOptionsConfiguration::MERCHANT_RETURN_COUNTRIES, json_encode($countries), false, null, 1);
        Configuration::updateValue(OrderReturnOptionsConfiguration::MERCHANT_RETURN_POLICY_URL, $urls, false, null, 1);
        Configuration::clearConfigurationCacheForTesting();

        $controller = $this->getMockBuilder(ProductController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getTemplateVarUrls', 'getTemplateVarPage', 'getShopLogo', 'getBreadcrumbLinks', 'getTemplateVarProduct', 'getCanonicalURL'])
            ->getMock();
        $context = clone Context::getContext();
        $context->shop = new Shop(1);
        $context->language = new Language($languageId);
        $context->currency = new Currency(1);
        $context->link = new Link();
        (new ReflectionProperty($controller, 'context'))->setValue($controller, $context);
        (new ReflectionProperty($controller, 'container'))->setValue($controller, self::$kernel->getContainer());
        $product = new Product();
        $product->id = 123;
        (new ReflectionProperty($controller, 'product'))->setValue($controller, $product);
        $values = ['name' => 'Synthetic product', 'description_short_text' => 'Fixture description', 'grouped_features' => [], 'show_price' => true, 'price_amount' => 12.34, 'seo_availability' => 'https://schema.org/InStock'];
        $presented = $this->getMockBuilder(ProductLazyArray::class)->disableOriginalConstructor()->onlyMethods(['offsetGet', 'offsetExists'])->getMock();
        $presented->method('offsetGet')->willReturnCallback(static fn ($key) => $values[$key] ?? null);
        $presented->method('offsetExists')->willReturnCallback(static fn ($key) => isset($values[$key]));
        $controller->method('getTemplateVarProduct')->willReturn($presented);
        $controller->method('getCanonicalURL')->willReturn('https://example.invalid/product');
        $controller->method('getTemplateVarUrls')->willReturn(['pages' => ['index' => 'https://example.invalid/'], 'current_url' => 'https://example.invalid/product']);
        $controller->method('getTemplateVarPage')->willReturn(['meta' => ['title' => 'Synthetic page']]);
        $controller->method('getShopLogo')->willReturn([]);
        $controller->method('getBreadcrumbLinks')->willReturn(['links' => []]);

        // Assert the complete public output, not the private policy-building implementation.
        $json = json_encode($controller->getStructuredData(), JSON_THROW_ON_ERROR);
        $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame($expected, $data['organization']['hasMerchantReturnPolicy'] ?? null);
        self::assertSame('Organization', $data['organization']['@type']);
        self::assertArrayNotHasKey('hasMerchantReturnPolicy', $data['product']);
        self::assertSame('Offer', $data['product']['offers']['@type']);
        self::assertSame(12.34, (float) $data['product']['offers']['price']);
        self::assertSame('Synthetic product', $data['product']['name']);
    }

    public static function providePolicies(): iterable
    {
        yield 'disabled is not no returns' => [false, 14, ['CA'], [], null];
        yield 'enabled without explicit territories' => [true, 14, [], [], null];
        yield 'market is not shop address' => [true, 14, ['CA', 'US'], [], ['@type' => 'MerchantReturnPolicy', 'applicableCountry' => ['CA', 'US'], 'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow', 'merchantReturnDays' => 14]];
        yield 'zero remains unlimited' => [true, 0, ['CA'], [], ['@type' => 'MerchantReturnPolicy', 'applicableCountry' => ['CA'], 'returnPolicyCategory' => 'https://schema.org/MerchantReturnUnlimitedWindow']];
        yield 'link independent of RMA' => [false, 30, [], [1 => 'https://example.invalid/returns'], ['@type' => 'MerchantReturnPolicy', 'merchantReturnLink' => 'https://example.invalid/returns']];
        yield 'French link in final JSON' => [false, 30, [], [1 => 'https://example.invalid/returns'], ['@type' => 'MerchantReturnPolicy', 'merchantReturnLink' => 'https://example.invalid/fr/retours'], true];
        yield 'link overrides numeric terms' => [true, 30, ['CA'], [1 => 'https://example.invalid/returns'], ['@type' => 'MerchantReturnPolicy', 'merchantReturnLink' => 'https://example.invalid/returns']];
    }
}
