<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Controllers;

use Cart;
use CartControllerCore;
use Configuration;
use Context;
use Cookie;
use Currency;
use CustomizationField;
use Language;
use Product;
use ReflectionClass;
use ReflectionProperty;
use StockAvailable;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Translation\Translator;
use Tools;

final class CartControllerCoreTest extends KernelTestCase
{
    private ?Cart $previousCart = null;
    private ?Cookie $previousCookie = null;
    private ?Currency $previousCurrency = null;
    private ?Cart $cart = null;
    private ?Product $product = null;
    private ?CustomizationField $customizationField = null;
    private array $previousGet;
    private array $previousPost;
    private bool $customizationFeatureActive;

    protected function setUp(): void
    {
        parent::setUp();

        $context = Context::getContext();
        $this->previousCart = $context->cart;
        $this->previousCurrency = $context->currency;
        $this->previousCookie = $context->cookie;
        $context->cookie = new Cookie('cart-controller-test');
        $context->currency = Currency::getDefaultCurrency();
        $this->previousGet = $_GET;
        $this->previousPost = $_POST;
        $this->customizationFeatureActive = (bool) Configuration::get('PS_CUSTOMIZATION_FEATURE_ACTIVE');
        $_GET = $_POST = [];
        Tools::resetRequest();

        $this->cart = $this->buildCart();
        self::assertTrue($this->cart->add());
        $context->cart = $this->cart;

        $this->product = new Product(null, false, (int) $context->language->id);
        $this->product->name = 'Cart controller regression product';
        $this->product->link_rewrite = 'cart-controller-regression-product';
        $this->product->active = true;
        $this->product->available_for_order = true;
        $this->product->price = 10;
        $this->product->minimal_quantity = 1;
        self::assertTrue($this->product->add());
        self::assertTrue($this->product->addToCategories([(int) Configuration::get('PS_HOME_CATEGORY')]));
        StockAvailable::setQuantity((int) $this->product->id, 0, 100);
    }

    protected function tearDown(): void
    {
        if ($this->cart && $this->cart->id) {
            $this->cart->delete();
        }
        if ($this->customizationField && $this->customizationField->id) {
            $this->customizationField->delete();
        }
        if ($this->product && $this->product->id) {
            $this->product->delete();
        }
        Configuration::updateValue('PS_CUSTOMIZATION_FEATURE_ACTIVE', $this->customizationFeatureActive);
        Context::getContext()->cart = $this->previousCart;
        Context::getContext()->currency = $this->previousCurrency;
        unset($_COOKIE[Context::getContext()->cookie->getName()]);
        Context::getContext()->cookie = $this->previousCookie;
        $_GET = $this->previousGet;
        $_POST = $this->previousPost;
        Tools::resetRequest();

        parent::tearDown();
    }

    /**
     * @dataProvider provideChangeModes
     */
    public function testMissingRequiredCustomizationDoesNotAddProduct(string $mode, string $errorKey): void
    {
        Configuration::updateValue('PS_CUSTOMIZATION_FEATURE_ACTIVE', true);
        $this->product->customizable = 1;
        $this->product->text_fields = 1;
        self::assertTrue($this->product->update());

        $this->customizationField = new CustomizationField();
        $this->customizationField->id_product = (int) $this->product->id;
        $this->customizationField->type = Product::CUSTOMIZE_TEXTFIELD;
        $this->customizationField->required = true;
        $names = [];
        foreach (Language::getIDs(false) as $languageId) {
            $names[(int) $languageId] = 'Required text';
        }
        $this->customizationField->name = $names;
        self::assertTrue($this->customizationField->add());
        self::assertFalse($this->product->hasAllRequiredCustomizableFields());

        $controller = $this->changeProduct($mode, 1);

        $this->assertQuantity(0);
        self::assertSame([
            'Please fill in all of the required fields, and then save your customizations.',
        ], $this->readProperty($controller, $errorKey));
    }

    public static function provideChangeModes(): array
    {
        return [
            'add' => ['add', 'errors'],
            'update' => ['update', 'updateOperationError'],
        ];
    }

    public function testZeroQuantityUpdateKeepsExistingQuantity(): void
    {
        self::assertTrue((bool) $this->cart->updateQty(2, (int) $this->product->id));
        $this->assertQuantity(2);

        $controller = $this->changeProduct('update', 0);

        $this->assertQuantity(2);
        self::assertSame(['Null quantity.'], $this->readProperty($controller, 'updateOperationError'));
        self::assertSame([], $controller->errors);
    }

    public function testMissingProductIdReportsOnlyValidationError(): void
    {
        $controller = $this->changeProduct('add', 1, 'up', 0);

        self::assertSame(['Product not found'], $controller->errors);
        $this->assertQuantity(0);
    }

    public function testValidAddUpdateAndDeleteStillWork(): void
    {
        $controller = $this->changeProduct('add', 2);
        $this->assertNoErrors($controller);
        $this->assertQuantity(2);

        $controller = $this->changeProduct('update', 1);
        $this->assertNoErrors($controller);
        $this->assertQuantity(3);

        $controller = $this->changeProduct('update', 1, 'down');
        $this->assertNoErrors($controller);
        $this->assertQuantity(2);

        $controller = $this->createController((int) $this->product->id, 1);
        $_POST = ['delete' => 1, 'id_product' => $this->product->id];
        Tools::resetRequest();
        $method = (new ReflectionClass(CartControllerCore::class))->getMethod('processDeleteProductInCart');
        $method->setAccessible(true);
        $method->invoke($controller);
        $this->assertNoErrors($controller);
        $this->assertQuantity(0);
    }

    /**
     * @dataProvider provideChangeModes
     */
    public function testNoCartIsCreatedForVisitorWithoutShopCookie(string $mode, string $errorKey): void
    {
        $this->useUnsavedCart();

        $controller = $this->changeProduct($mode, 1);

        self::assertNull($this->cart->id);
        self::assertSame([
            'Your cart could not be created. Please make sure cookies are enabled in your browser, then try again.',
        ], $this->readProperty($controller, $errorKey));
    }

    public function testCartIsCreatedForVisitorWithShopCookie(): void
    {
        $this->useUnsavedCart();
        $_COOKIE[Context::getContext()->cookie->getName()] = 'sent-by-browser';

        $controller = $this->changeProduct('add', 1);

        $this->assertNoErrors($controller);
        self::assertSame((int) $this->cart->id, (int) Context::getContext()->cookie->id_cart);
        $this->assertQuantity(1);
    }

    private function useUnsavedCart(): void
    {
        $this->cart->delete();
        $this->cart = Context::getContext()->cart = $this->buildCart();
    }

    private function buildCart(): Cart
    {
        $context = Context::getContext();
        $cart = new Cart();
        $cart->id_lang = (int) $context->language->id;
        $cart->id_currency = (int) $context->currency->id;
        $cart->id_shop = (int) $context->shop->id;
        $cart->id_shop_group = (int) $context->shop->id_shop_group;

        return $cart;
    }

    private function changeProduct(string $mode, int $quantity, string $operator = 'up', ?int $productId = null): CartControllerCore
    {
        $productId = $productId ?? (int) $this->product->id;
        $_POST = [
            $mode => 1,
            'id_product' => $productId,
            'id_customization' => 0,
            'qty' => $quantity,
            'op' => $operator,
        ];
        Tools::resetRequest();
        $controller = $this->createController($productId, $quantity);
        $method = (new ReflectionClass(CartControllerCore::class))->getMethod('processChangeProductInCart');
        $method->setAccessible(true);
        $method->invoke($controller);

        return $controller;
    }

    /**
     * Exercise the cart operation without the constructor/init HTTP redirects and cookie handling,
     * following the other legacy controller integration tests.
     */
    private function createController(int $productId, int $quantity): CartControllerCore
    {
        $controller = (new ReflectionClass(CartControllerCore::class))->newInstanceWithoutConstructor();
        foreach ([
            'context' => Context::getContext(),
            'translator' => new Translator('en-US'),
            'id_product' => $productId,
            'id_product_attribute' => 0,
            'customization_id' => 0,
            'id_address_delivery' => 0,
            'qty' => $quantity,
        ] as $name => $value) {
            $property = new ReflectionProperty(CartControllerCore::class, $name);
            $property->setAccessible(true);
            $property->setValue($controller, $value);
        }

        return $controller;
    }

    private function readProperty(CartControllerCore $controller, string $name): array
    {
        $property = new ReflectionProperty(CartControllerCore::class, $name);
        $property->setAccessible(true);

        return $property->getValue($controller);
    }

    private function assertNoErrors(CartControllerCore $controller): void
    {
        self::assertSame([], $controller->errors);
        self::assertSame([], $this->readProperty($controller, 'updateOperationError'));
    }

    private function assertQuantity(int $expected): void
    {
        // Read persisted state so that an in-memory cart cache cannot hide a mutation.
        $cart = new Cart((int) $this->cart->id);
        $quantity = $cart->getProductQuantity((int) $this->product->id, 0, 0);
        self::assertSame($expected, (int) $quantity['quantity']);
    }
}
