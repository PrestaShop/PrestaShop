<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes\Controller;

use Cart;
use Context;
use Controller;
use Cookie;
use Currency;
use Customer;
use FrontController;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use Tools;

class RecoverCartTest extends TestCase
{
    private Cart $cart;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cart = new Cart();
        $this->cart->id_customer = (int) Customer::getCustomers()[0]['id_customer'];
        $this->cart->id_currency = Currency::getDefaultCurrencyId();
        $this->cart->id_lang = (int) Context::getContext()->language->id;
        $this->cart->add();

        $_GET['recover_cart'] = (string) $this->cart->id;
        $_GET['token_cart'] = md5(_COOKIE_KEY_ . 'recover_cart_' . $this->cart->id);
        Tools::resetRequest();
    }

    protected function tearDown(): void
    {
        unset($_GET['recover_cart'], $_GET['token_cart']);
        Tools::resetRequest();
        $this->cart->delete();

        parent::tearDown();
    }

    /**
     * FrontController::init() recovers the cart before it sets the context currency, while updating the
     * customer can save a cart and run modules that compute its totals.
     */
    public function testTheContextHasACurrencyWhenTheCustomerIsUpdated(): void
    {
        $cookie = new Cookie('recover_cart_test', '', null, null, true);
        $cookie->disallowWriting();
        unset($cookie->id_currency);

        $context = $this->getMockBuilder(Context::class)->onlyMethods(['updateCustomer'])->getMock();
        $context->cookie = $cookie;
        $context->currency = null;

        $precision = null;
        $context->expects($this->once())
            ->method('updateCustomer')
            ->willReturnCallback(static function () use ($context, &$precision): void {
                $precision = $context->getComputingPrecision();
            });

        self::assertSame((int) $this->cart->id, $this->recoverCart($context));
        self::assertSame((int) Currency::getDefaultCurrency()->precision, $precision);
        self::assertEmpty($cookie->id_currency, 'the currency must still be selectable from the detected country');
    }

    private function recoverCart(Context $context): int|false
    {
        // The constructor of a front controller boots a whole page context, which recoverCart() does not need
        $controller = (new ReflectionClass(FrontController::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(Controller::class, 'context'))->setValue($controller, $context);

        return (new ReflectionMethod(FrontController::class, 'recoverCart'))->invoke($controller);
    }
}
