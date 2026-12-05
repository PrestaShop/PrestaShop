<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Adapter\Cart\QueryHandler;

use Address;
use Cache;
use Carrier;
use Cart;
use CartRule;
use Configuration;
use Context;
use Country;
use Currency;
use Customer;
use Db;
use Group;
use Module;
use PDO;
use PrestaShop\PrestaShop\Adapter\Cart\QueryHandler\GetCartTotalForViewingHandler;
use PrestaShop\PrestaShop\Core\Domain\Cart\Query\GetCartTotalForViewing;
use Product;
use RangePrice;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tax;
use TaxRule;
use TaxRulesGroup;
use Tools;

final class GetCartProductsTotalForViewingHandlerTest extends KernelTestCase
{
    public static int $carrierCalls = 0;

    private PDO $connection;
    private Context $contextBackup;
    private array $configurationBackup = [];

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();
        global $kernel;
        $kernel = self::$kernel;
        $context = Context::getContext();
        $this->contextBackup = clone $context;
        $context->container = self::getContainer();
        $context->currency = Currency::getDefaultCurrency();
        $this->connection = Db::getInstance()->getLink();
        $this->connection->beginTransaction();
        $settings = [
            'PS_ORDER_OUT_OF_STOCK' => true,
            'PS_TAX_ADDRESS_TYPE' => 'id_address_invoice',
            'PS_TAX' => true,
            'PS_CART_RULE_FEATURE_ACTIVE' => true,
            'PS_GROUP_FEATURE_ACTIVE' => true,
            'PS_SHIPPING_HANDLING' => 0,
            'PS_SHIPPING_FREE_PRICE' => 0,
            'PS_SHIPPING_FREE_WEIGHT' => 0,
        ];
        $this->configurationBackup = [];
        foreach ($settings as $name => $value) {
            $this->configurationBackup[$name] = Configuration::get($name);
            Configuration::set($name, $value);
        }
        Db::getInstance()->execute('UPDATE ' . _DB_PREFIX_ . 'cart_rule SET active = 0');
        Cart::resetStaticCache();
        Group::clearCachedValues();
        Module::resetStaticCache();
    }

    protected function tearDown(): void
    {
        if (isset($this->connection) && $this->connection->inTransaction()) {
            $this->connection->rollBack();
        }
        foreach ($this->configurationBackup as $name => $value) {
            Configuration::set($name, $value);
        }
        foreach (isset($this->contextBackup) ? get_object_vars($this->contextBackup) : [] as $name => $value) {
            Context::getContext()->$name = $value;
        }
        Cart::resetStaticCache();
        Group::clearCachedValues();
        Module::resetStaticCache();
        Cache::clean('*');
        parent::tearDown();
    }

    /**
     * @dataProvider provideTaxAndDiscountCases
     */
    public function testProductsOnlySkipsCarrierQuotesAndPreservesAmounts(bool $withTax, int $rate, string $discount): void
    {
        $cart = $this->createCart($withTax, $rate, $discount);
        $before = $this->amounts($cart);
        self::assertSame(20.0, $before['products_ht'], 'The fixture must contain its two physical products.');
        self::assertGreaterThan(0, $before['shipping_ht'], 'The fixture must have a paid carrier quote.');
        $handler = new GetCartTotalForViewingHandler();

        $this->resetQuotes();
        $products = $handler->handle(new GetCartTotalForViewing((int) $cart->id, true));
        self::assertSame(0, self::$carrierCalls, 'The products-only query must not ask the carrier for a quote.');
        $expectedProducts = $withTax ? 20.0 * (1 + $rate / 100) : 20.0;
        self::assertEqualsWithDelta($expectedProducts, $products->getTotalProducts(), 0.000001);

        $this->resetQuotes();
        $full = $handler->handle(new GetCartTotalForViewing((int) $cart->id));
        self::assertGreaterThan(0, self::$carrierCalls, 'The default query must retain real shipping calculation.');
        self::assertSame($products->getTotalProducts(), $full->getTotalProducts());
        self::assertEqualsWithDelta((float) $cart->getOrderTotal($withTax), $full->getTotal(), 0.000001);
        self::assertSame($before, $this->amounts($cart), 'Products, discounts, shipping, totals and taxes must not change.');
        self::assertGreaterThan($before['products_ht'], $before['products_ttc']);
        if ($discount === 'none') {
            self::assertSame(0.0, $before['discounts_ht']);
        } else {
            self::assertGreaterThan(0, $before['discounts_ht'], 'The discount fixture must actually apply.');
        }
        self::assertTrue($this->connection->inTransaction(), 'All fixture writes must remain transactional.');
    }

    public static function provideTaxAndDiscountCases(): iterable
    {
        foreach ([false, true] as $withTax) {
            foreach ([10, 20] as $rate) {
                foreach (['none', 'percent', 'fixed_ht', 'fixed_ttc'] as $discount) {
                    yield ($withTax ? 'TTC' : 'HT') . '-' . $rate . '-' . $discount => [$withTax, $rate, $discount];
                }
            }
        }
    }

    private function resetQuotes(): void
    {
        Cart::resetStaticCache();
        Cache::clean('*');
        self::$carrierCalls = 0;
    }

    private function amounts(Cart $cart): array
    {
        return [
            'products_ht' => (float) $cart->getOrderTotal(false, Cart::ONLY_PRODUCTS),
            'products_ttc' => (float) $cart->getOrderTotal(true, Cart::ONLY_PRODUCTS),
            'discounts_ht' => (float) $cart->getOrderTotal(false, Cart::ONLY_DISCOUNTS),
            'discounts_ttc' => (float) $cart->getOrderTotal(true, Cart::ONLY_DISCOUNTS),
            'shipping_ht' => (float) $cart->getTotalShippingCost(null, false),
            'shipping_ttc' => (float) $cart->getTotalShippingCost(null, true),
            'total_ht' => (float) $cart->getOrderTotal(false),
            'total_ttc' => (float) $cart->getOrderTotal(true),
        ];
    }

    private function createCart(bool $withTax, int $rate, string $discount): Cart
    {
        $lang = (int) Configuration::get('PS_LANG_DEFAULT');
        $group = new Group();
        $group->name = [$lang => 'Cart grid tax display'];
        $group->price_display_method = $withTax ? PS_TAX_INC : PS_TAX_EXC;
        self::assertTrue((bool) $group->add());
        $customer = new Customer();
        $customer->firstname = 'Cart';
        $customer->lastname = 'Grid';
        $customer->email = uniqid('cart-grid-', true) . '@example.invalid';
        $customer->passwd = Tools::hash('CartGridTestPassword42');
        $customer->id_default_group = (int) $group->id;
        self::assertTrue((bool) $customer->add());
        Context::getContext()->customer = $customer;
        Group::clearCachedValues();
        $address = new Address();
        $address->id_customer = (int) $customer->id;
        $address->id_country = (int) Configuration::get('PS_COUNTRY_DEFAULT');
        $address->firstname = 'Cart';
        $address->lastname = 'Grid';
        $address->address1 = '1 Test Street';
        $address->city = 'Paris';
        $address->postcode = '75001';
        $address->alias = 'Cart grid';
        self::assertTrue((bool) $address->save());
        $tax = new Tax();
        $tax->name = [$lang => 'Cart grid tax'];
        $tax->rate = $rate;
        $tax->active = true;
        self::assertTrue((bool) $tax->save());
        $taxGroup = new TaxRulesGroup();
        $taxGroup->name = 'Cart grid taxes';
        $taxGroup->active = true;
        self::assertTrue((bool) $taxGroup->save());
        $taxRule = new TaxRule();
        $taxRule->id_country = (int) $address->id_country;
        $taxRule->id_tax = (int) $tax->id;
        $taxRule->id_tax_rules_group = (int) $taxGroup->id;
        self::assertTrue((bool) $taxRule->save());
        $module = Module::getInstanceByName('cartgridcarrier');
        self::assertTrue((bool) $module->install());
        $carrier = new Carrier(null, $lang);
        $carrier->name = 'Cart grid test carrier';
        $carrier->delay = 'Test only';
        $carrier->active = true;
        $carrier->is_module = true;
        $carrier->shipping_external = true;
        $carrier->need_range = true;
        $carrier->shipping_method = Carrier::SHIPPING_METHOD_PRICE;
        $carrier->external_module_name = 'cartgridcarrier';
        $carrier->shipping_handling = false;
        self::assertTrue((bool) $carrier->save());
        $carrier = new Carrier((int) $carrier->id, $lang);
        $carrier->setTaxRulesGroup((int) $taxGroup->id);
        $range = new RangePrice();
        $range->id_carrier = (int) $carrier->id;
        $range->delimiter1 = 0;
        $range->delimiter2 = 100000;
        self::assertTrue((bool) $range->save());
        $carrier->addZone((int) Country::getIdZone((int) $address->id_country));
        $carrier->setGroups([(int) $group->id]);
        $product = new Product(null, false, $lang);
        $product->name = 'Cart grid product';
        $product->link_rewrite = 'cart-grid-product';
        $product->price = 10;
        $product->id_tax_rules_group = (int) $taxGroup->id;
        self::assertTrue((bool) $product->save());
        $product->setCarriers([(int) $carrier->id_reference]);
        $cart = new Cart(null, $lang);
        $cart->id_customer = (int) $customer->id;
        $cart->id_currency = (int) Context::getContext()->currency->id;
        $cart->id_address_delivery = $cart->id_address_invoice = (int) $address->id;
        $cart->id_carrier = (int) $carrier->id;
        $cart->delivery_option = json_encode([$address->id => $carrier->id . ',']);
        self::assertTrue((bool) $cart->save());
        Context::getContext()->cart = $cart;
        self::assertTrue((bool) $cart->updateQty(2, (int) $product->id));
        if ($discount !== 'none') {
            $rule = new CartRule(null, $lang);
            $rule->name = 'Cart grid discount';
            $rule->code = uniqid('grid-');
            $rule->date_from = date('Y-m-d H:i:s', time() - 86400);
            $rule->date_to = date('Y-m-d H:i:s', time() + 86400);
            $rule->id_customer = (int) $customer->id;
            $rule->quantity = $rule->quantity_per_user = 10;
            $rule->active = true;
            $rule->reduction_percent = $discount === 'percent' ? 5 : 0;
            $rule->reduction_amount = $discount === 'percent' ? 0 : 5;
            $rule->reduction_tax = $discount === 'fixed_ttc';
            $rule->reduction_currency = (int) $cart->id_currency;
            self::assertTrue((bool) $rule->save());
            self::assertTrue((bool) $cart->addCartRule((int) $rule->id));
        }

        return $cart;
    }
}
