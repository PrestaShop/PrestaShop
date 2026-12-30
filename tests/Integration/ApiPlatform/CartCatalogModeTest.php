<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\ApiPlatform;

use Cart;
use Configuration;
use Context;
use Currency;
use PHPUnit\Framework\TestCase;
use Shop;
use Tests\Resources\Resetter\ConfigurationResetter;

/**
 * Cart::updateQty() applies the catalog mode only outside the back office, so it runs in this suite,
 * which has no _PS_ADMIN_DIR_, like the Admin API.
 */
class CartCatalogModeTest extends TestCase
{
    private Cart $cart;

    private ?Cart $previousCart;

    private ?Currency $previousCurrency;

    protected function setUp(): void
    {
        parent::setUp();
        Configuration::updateGlobalValue('PS_CATALOG_MODE', 1);
        Configuration::resetStaticCache();

        $this->cart = new Cart();
        $this->cart->id_currency = (int) Configuration::get('PS_CURRENCY_DEFAULT');
        $this->cart->id_lang = (int) Configuration::get('PS_LANG_DEFAULT');
        $this->cart->id_shop = 1;
        $this->cart->id_shop_group = 1;
        $this->cart->add();

        $context = Context::getContext();
        $this->previousCart = $context->cart;
        $this->previousCurrency = $context->currency;
        $context->cart = $this->cart;
        $context->currency = new Currency($this->cart->id_currency);
    }

    protected function tearDown(): void
    {
        $this->cart->delete();
        Context::getContext()->cart = $this->previousCart;
        Context::getContext()->currency = $this->previousCurrency;
        ConfigurationResetter::resetConfiguration();
        parent::tearDown();
    }

    public function testCatalogModeRefusesToAddAProductToACart(): void
    {
        self::assertFalse(defined('_PS_ADMIN_DIR_'));
        self::assertTrue(Configuration::isCatalogMode());
        self::assertFalse($this->addProductToCart(false));
    }

    public function testCatalogModeDoesNotApplyToTheCartOfAnOrderBeingEdited(): void
    {
        self::assertTrue($this->addProductToCart(true));
    }

    private function addProductToCart(bool $useOrderPrices): bool|int
    {
        return $this->cart->updateQty(1, 1, null, false, 'up', 0, new Shop(1), false, true, true, $useOrderPrices);
    }
}
