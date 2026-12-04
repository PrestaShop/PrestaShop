<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes;

use Cache;
use Configuration;
use Context;
use Db;
use PrestaShop\PrestaShop\Adapter\StockManager as AdapterStockManager;
use Product;
use Shop;
use ShopUrl;
use StockAvailable;
use Tests\Resources\DatabaseDump;
use Tests\TestCase\SymfonyIntegrationTestCase;

/**
 * @see https://github.com/PrestaShop/PrestaShop/issues/43509
 */
class StockAvailableNullShopOrphanTest extends SymfonyIntegrationTestCase
{
    private const TABLES = [
        'configuration',
        'shop',
        'shop_group',
        'shop_url',
        'product',
        'product_shop',
        'product_lang',
        'stock_available',
        'stock_mvt',
    ];

    private int $secondShopId;

    private int $productId;

    protected function setUp(): void
    {
        DatabaseDump::restoreTables(self::TABLES);
        parent::setUp();

        Configuration::updateGlobalValue('PS_MULTISHOP_FEATURE_ACTIVE', '1');
        Db::getInstance()->update('shop_group', ['share_stock' => 0], 'id_shop_group = 1');

        $shop = new Shop();
        $shop->active = true;
        $shop->id_shop_group = 1;
        $shop->id_category = 2;
        $shop->theme_name = _THEME_NAME_;
        $shop->name = 'Second shop stock orphan';
        $shop->add();
        $this->secondShopId = (int) $shop->id;

        $shopUrl = new ShopUrl();
        $shopUrl->id_shop = $this->secondShopId;
        $shopUrl->active = true;
        $shopUrl->main = true;
        $shopUrl->domain = 'localhost';
        $shopUrl->domain_ssl = 'localhost';
        $shopUrl->physical_uri = '/second-shop-stock/';
        $shopUrl->virtual_uri = '';
        $shopUrl->add();

        Shop::resetStaticCache();
        Shop::setContext(Shop::CONTEXT_SHOP, 1);
        Context::getContext()->shop = new Shop(1);

        $idLang = (int) Configuration::get('PS_LANG_DEFAULT');
        $product = new Product(null, false, $idLang);
        $product->name = 'Stock orphan test';
        $product->link_rewrite = 'stock-orphan-test';
        $product->price = 10;
        $product->id_shop_default = 1;
        $product->active = true;
        self::assertTrue($product->add());
        $this->productId = (int) $product->id;

        // Keep a known stock row for shop 1 only.
        Db::getInstance()->delete('stock_available', 'id_product = ' . $this->productId);
        StockAvailable::setQuantity($this->productId, 0, 5, 1, false);
        Cache::clean('StockAvailable::*');
    }

    protected function tearDown(): void
    {
        DatabaseDump::restoreTables(self::TABLES);
        Cache::clean('StockAvailable::*');
        Cache::clean('objectmodel_Product_*');
        Cache::clean('objectmodel_Shop_*');
        Shop::resetStaticCache();
        Shop::resetContext();
        parent::tearDown();
    }

    public function testSetQuantityFromOtherShopContextDoesNotCreateOrphanRow(): void
    {
        Shop::setContext(Shop::CONTEXT_SHOP, $this->secondShopId);
        Context::getContext()->shop = new Shop($this->secondShopId);

        StockAvailable::setQuantity($this->productId, 0, 7, 1);
        StockAvailable::setQuantity($this->productId, 0, 9, 1);

        self::assertSame(0, $this->countOrphanRows());
        self::assertSame(9, $this->getShopQuantity(1));
    }

    public function testSetQuantityInGroupContextWithoutShopDoesNotCreateOrphanRow(): void
    {
        Db::getInstance()->delete('stock_available', 'id_product = ' . $this->productId);
        Cache::clean('StockAvailable::*');

        Shop::setContext(Shop::CONTEXT_GROUP, 1);
        Context::getContext()->shop = new Shop(1);

        self::assertFalse(StockAvailable::setQuantity($this->productId, 0, 4, null, false));
        self::assertSame(0, $this->countOrphanRows());
    }

    public function testGetStockAvailableByProductInGroupContextDoesNotCreateOrphanRow(): void
    {
        Db::getInstance()->delete('stock_available', 'id_product = ' . $this->productId);
        Cache::clean('StockAvailable::*');

        Shop::setContext(Shop::CONTEXT_GROUP, 1);
        Context::getContext()->shop = new Shop(1);

        $stockAvailable = (new AdapterStockManager())->getStockAvailableByProduct(
            new Product($this->productId),
            0,
            null
        );

        self::assertEmpty($stockAvailable->id);
        self::assertSame(0, $this->countOrphanRows());
    }

    private function countOrphanRows(): int
    {
        return (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'stock_available`
            WHERE `id_product` = ' . $this->productId . '
              AND `id_shop` = 0
              AND `id_shop_group` = 0'
        );
    }

    private function getShopQuantity(int $idShop): int
    {
        return (int) Db::getInstance()->getValue(
            'SELECT `quantity` FROM `' . _DB_PREFIX_ . 'stock_available`
            WHERE `id_product` = ' . $this->productId . '
              AND `id_product_attribute` = 0
              AND `id_shop` = ' . $idShop
        );
    }
}
