<?php

/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes;

use Address;
use Cache;
use Cart;
use Configuration;
use Context;
use Customer;
use CustomizationField;
use HTMLTemplateOrderSlip;
use ObjectModel;
use Order;
use OrderDetail;
use OrderSlip;
use Product;
use StockAvailable;
use Tests\Resources\DatabaseDump;
use Tests\TestCase\SymfonyIntegrationTestCase;

/**
 * Since 9.0.0 the customization.quantity column is no longer maintained: the quantity of a
 * customization is the one of its cart_product row.
 */
final class CustomizationQuantityTest extends SymfonyIntegrationTestCase
{
    public static function tearDownAfterClass(): void
    {
        try {
            DatabaseDump::restoreAllTables();
            Configuration::resetStaticCache();
            Product::resetStaticCache();
            Cart::resetStaticCache();
            ObjectModel::resetStaticCache();
            Cache::clean('*');
        } finally {
            parent::tearDownAfterClass();
        }
    }

    protected function setUp(): void
    {
        // Restore fixtures before the base class initializes the context and kernel.
        DatabaseDump::restoreAllTables();
        parent::setUp();

        Configuration::updateValue('PS_CUSTOMIZATION_FEATURE_ACTIVE', 1);
    }

    public function testCustomizedDatasCarryTheQuantityOfTheCartLine(): void
    {
        $product = $this->createCustomizableProduct();
        $field = $this->createTextField($product);
        $cart = $this->createCart();

        $firstCustomizationId = $this->addCustomizedProduct($cart, $product, $field, 'First text', 2);
        $secondCustomizationId = $this->addCustomizedProduct($cart, $product, $field, 'Second text', 3);

        $customizedDatas = Product::getAllCustomizedDatas((int) $cart->id);
        self::assertIsArray($customizedDatas);
        $customizations = $customizedDatas[(int) $product->id][0][(int) $cart->id_address_delivery];
        self::assertSame(2, $customizations[$firstCustomizationId]['quantity']);
        self::assertSame(3, $customizations[$secondCustomizationId]['quantity']);
    }

    public function testOrderSlipPrintsTheRefundedQuantityOfACustomizedLine(): void
    {
        $product = $this->createCustomizableProduct();
        $field = $this->createTextField($product);
        $cart = $this->createCart();
        $this->addCustomizedProduct($cart, $product, $field, 'Refunded text', 3);

        $order = $this->createOrder($cart);
        $details = OrderDetail::getList((int) $order->id);
        self::assertCount(1, $details);
        $orderDetail = new OrderDetail((int) $details[0]['id_order_detail']);
        self::assertSame(3, (int) $orderDetail->product_quantity);

        // Refund one of the three customized items.
        self::assertTrue((bool) OrderSlip::create($order, [[
            'id_order_detail' => (int) $orderDetail->id,
            'quantity' => 1,
            'unit_price' => (float) $orderDetail->unit_price_tax_excl,
            'total_price_tax_excl' => (float) $orderDetail->unit_price_tax_excl,
            'total_price_tax_incl' => (float) $orderDetail->unit_price_tax_incl,
        ]]));
        $orderSlips = OrderSlip::getOrdersSlip((int) $order->id_customer, (int) $order->id);
        self::assertCount(1, $orderSlips);
        $orderSlip = new OrderSlip((int) $orderSlips[0]['id_order_slip']);

        $smarty = clone Context::getContext()->smarty;
        $smarty->escape_html = false;
        $content = (new HTMLTemplateOrderSlip($orderSlip, $smarty))->getContent();

        self::assertStringContainsString('Refunded text', $content);
        preg_match_all('~<tr class="customization_data[^"]*">.*?<td class="center">\(([0-9]+)\)</td>~s', $content, $matches);
        self::assertSame(['1'], $matches[1]);
    }

    private function createCustomizableProduct(): Product
    {
        $product = new Product(null, false, (int) Context::getContext()->language->id);
        $product->name = 'Customization quantity';
        $product->link_rewrite = 'customization-quantity';
        $product->active = true;
        $product->available_for_order = true;
        $product->price = 10.0;
        $product->customizable = 1;
        $product->text_fields = 1;
        self::assertTrue($product->add());
        StockAvailable::setQuantity((int) $product->id, 0, 100);

        return $product;
    }

    private function createTextField(Product $product): CustomizationField
    {
        $field = new CustomizationField();
        $field->id_product = (int) $product->id;
        $field->type = Product::CUSTOMIZE_TEXTFIELD;
        $field->required = false;
        $field->name = [(int) Context::getContext()->language->id => 'Text field'];
        self::assertTrue($field->add());

        return $field;
    }

    /**
     * Creates a customer, an address and a cart dedicated to the test.
     */
    private function createCart(): Cart
    {
        $context = Context::getContext();
        $customer = new Customer();
        $customer->firstname = 'Customization';
        $customer->lastname = 'Quantity';
        $customer->email = 'customization-quantity-' . uniqid() . '@example.com';
        $customer->passwd = password_hash('CustomizationQuantity', PASSWORD_BCRYPT);
        $customer->id_default_group = (int) Configuration::get('PS_CUSTOMER_GROUP');
        self::assertTrue($customer->add());
        $context->customer = $customer;

        $address = new Address();
        $address->id_customer = (int) $customer->id;
        $address->id_country = (int) $context->country->id;
        $address->firstname = $customer->firstname;
        $address->lastname = $customer->lastname;
        $address->alias = 'Customization quantity';
        $address->address1 = '1 Test Street';
        $address->city = 'Test City';
        $address->postcode = '33133';
        self::assertTrue($address->add());

        $cart = new Cart();
        $cart->id_customer = (int) $customer->id;
        $cart->id_address_delivery = (int) $address->id;
        $cart->id_address_invoice = (int) $address->id;
        $cart->id_lang = (int) $context->language->id;
        $cart->id_currency = (int) $context->currency->id;
        $cart->id_shop = (int) $context->shop->id;
        $cart->id_shop_group = (int) $context->shop->id_shop_group;
        $cart->secure_key = $customer->secure_key;
        self::assertTrue($cart->add());
        $context->cart = $cart;

        return $cart;
    }

    /**
     * Fills the text field then adds the customized product, as the product page does.
     */
    private function addCustomizedProduct(Cart $cart, Product $product, CustomizationField $field, string $text, int $quantity): int
    {
        $customizationId = (int) $cart->addTextFieldToProduct((int) $product->id, (int) $field->id, Product::CUSTOMIZE_TEXTFIELD, $text, true);
        self::assertGreaterThan(0, $customizationId);
        self::assertTrue($cart->updateQty($quantity, (int) $product->id, 0, $customizationId));
        Cart::resetStaticCache();

        return $customizationId;
    }

    /**
     * Creates the order and its lines from the cart, without checkout.
     */
    private function createOrder(Cart $cart): Order
    {
        $order = new Order();
        $order->id_cart = (int) $cart->id;
        $order->id_customer = (int) $cart->id_customer;
        $order->secure_key = $cart->secure_key;
        $order->id_address_delivery = (int) $cart->id_address_delivery;
        $order->id_address_invoice = (int) $cart->id_address_invoice;
        $order->id_currency = (int) $cart->id_currency;
        $order->id_lang = (int) $cart->id_lang;
        $order->id_shop = (int) $cart->id_shop;
        $order->id_shop_group = (int) $cart->id_shop_group;
        $order->id_carrier = 0;
        $order->payment = 'Test payment';
        $order->module = 'test';
        $order->total_paid = $order->total_paid_real = 0.0;
        $order->total_products = $order->total_products_wt = 0.0;
        $order->conversion_rate = (float) Context::getContext()->currency->conversion_rate;
        self::assertTrue($order->add());

        (new OrderDetail())->createList($order, $cart, (int) Configuration::get('PS_OS_CHEQUE'), $cart->getProducts(true));

        return $order;
    }
}
