<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes;

use Cart;
use Configuration as LegacyConfiguration;
use Context;
use Product;
use ProductAssembler;
use Shop as LegacyShop;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\Integration\Utility\ContextMocker;
use Tests\Resources\DatabaseDump;

/**
 * A cart shared between two shops of a group can hold a product associated with the first shop only.
 * Browsing the second shop, the cart presentation must price it in its own shop, as the totals do,
 * instead of leaving null prices that break Locale::formatPrice().
 */
class CartProductOtherShopPriceTest extends KernelTestCase
{
    private const TABLES_TO_RESTORE = ['shop', 'shop_group', 'cart', 'cart_product', 'configuration'];
    private const PRODUCT_ID = 1;

    private static int $secondShopId;
    private static int $cartId;

    private ContextMocker $contextMocker;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        DatabaseDump::restoreTables(self::TABLES_TO_RESTORE);
        LegacyConfiguration::resetStaticCache();
        LegacyShop::resetStaticCache();
        self::bootKernel();

        $configuration = self::$kernel->getContainer()->get('prestashop.adapter.legacy.configuration');
        $configuration->set('PS_MULTISHOP_FEATURE_ACTIVE', 1);

        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        // Share carts in the default group, and add a second shop to it. Product 1 stays in shop 1 only.
        $connection->update(_DB_PREFIX_ . 'shop_group', ['share_customer' => 1, 'share_order' => 1], ['id_shop_group' => 1]);
        $connection->insert(_DB_PREFIX_ . 'shop', [
            'id_shop_group' => 1, 'name' => 'test_shop_shared_cart', 'color' => '',
            'id_category' => 2, 'theme_name' => 'classic', 'active' => 1, 'deleted' => 0,
        ]);
        self::$secondShopId = (int) $connection->lastInsertId();
        LegacyShop::resetStaticCache();

        $cart = new Cart();
        $cart->id_shop_group = 1;
        $cart->id_shop = 1;
        $cart->id_currency = (int) LegacyConfiguration::get('PS_CURRENCY_DEFAULT');
        $cart->id_lang = (int) LegacyConfiguration::get('PS_LANG_DEFAULT');
        $cart->add();
        self::$cartId = (int) $cart->id;

        $connection->insert(_DB_PREFIX_ . 'cart_product', [
            'id_cart' => self::$cartId,
            'id_product' => self::PRODUCT_ID,
            'id_product_attribute' => (int) Product::getDefaultAttribute(self::PRODUCT_ID),
            'id_shop' => 1,
            'id_address_delivery' => 0,
            'id_customization' => 0,
            'quantity' => 1,
            'date_add' => date('Y-m-d H:i:s'),
        ]);
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        DatabaseDump::restoreTables(self::TABLES_TO_RESTORE);
        LegacyShop::resetStaticCache();
        LegacyConfiguration::resetStaticCache();
    }

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();
        $this->contextMocker = (new ContextMocker())->mockContext();

        // The customer browses the second shop with the cart filled in the first one.
        $context = Context::getContext();
        $context->shop = new LegacyShop(self::$secondShopId);
        $context->cart = new Cart(self::$cartId);
    }

    protected function tearDown(): void
    {
        $this->contextMocker->resetContext();
        parent::tearDown();
    }

    public function testCartProductIsPricedInItsOwnShop(): void
    {
        $products = Context::getContext()->cart->getProducts(true);

        self::assertCount(1, $products);
        // The reduction comes from Product::getProductProperties(), so it must be priced in the first shop too.
        self::assertNotNull($products[0]['reduction']);
        self::assertGreaterThan(0, $this->firstShopPrice(true));
        self::assertEqualsWithDelta($this->firstShopPrice(true), (float) $products[0]['reduction'], 0.000001);
        self::assertEqualsWithDelta($this->firstShopPrice(false), (float) $products[0]['price_without_reduction'], 0.000001);
        self::assertSame(self::$secondShopId, (int) Context::getContext()->shop->id, 'the page keeps the current shop');
    }

    public function testAssembledCartProductIsPricedInItsOwnShop(): void
    {
        $context = Context::getContext();
        $rawProducts = $context->cart->getProducts(true);

        $assembled = (new ProductAssembler($context))->assembleProducts($rawProducts);

        self::assertNotNull($assembled[0]['price_without_reduction']);
        self::assertNotNull($assembled[0]['price_without_reduction_without_tax']);
        self::assertEqualsWithDelta($this->firstShopPrice(false), (float) $assembled[0]['price_without_reduction'], 0.000001);
        self::assertSame(self::$secondShopId, (int) $context->shop->id, 'the page keeps the current shop');
    }

    /**
     * The tax-included price of the product in the first shop: its reduction alone, or its price before reduction.
     */
    private function firstShopPrice(bool $onlyReduction): float
    {
        $firstShopContext = Context::getContext()->cloneContext();
        $firstShopContext->shop = new LegacyShop(1);
        $specificPriceOutput = null;

        return (float) Product::getPriceStatic(
            self::PRODUCT_ID,
            true,
            (int) Product::getDefaultAttribute(self::PRODUCT_ID),
            6,
            null,
            $onlyReduction,
            $onlyReduction,
            1,
            false,
            null,
            null,
            null,
            $specificPriceOutput,
            true,
            true,
            $firstShopContext
        );
    }
}
